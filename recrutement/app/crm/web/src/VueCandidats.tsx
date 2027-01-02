/**
 * Écran « Candidats » de la refonte « visuel 3 » (client, oct. 2026 : menu à
 * gauche, liste au milieu, détail à droite ; « le plus avancé = l'étape la
 * plus haute » ; à l'arrivée, les candidats ET les localisations).
 *
 * Liste du milieu : classée par étape (la plus haute en tête), puis par
 * mouvement le plus récent — sauf « À traiter », qui garde l'ordre de ses
 * motifs. Volet de droite : la fiche du candidat choisi (FicheCandidat, la
 * même, rendue dans le volet), sinon la vue d'ensemble — les questionnaires
 * remplis par localisation. Un séparateur d'étape ouvre l'entonnoir de l'étape.
 * La règle « une seule surface pour le parcours » tient : la fiche est la
 * même, elle change seulement de place.
 */
import { BadgeLangue } from './langueLieu'
import { useState } from 'react'
import type { Candidate, MotifATraiter, Phase, Stage } from './data'
import { clamp, estFerme, GROUPES_NOUVEAU, groupeNouveau, phaseInk } from './data'

const ACCENT = '#8D1D2C'
/** L'or de l'onglet « Nouveaux » (menu) — repris en tête de sa liste. */
export const OR = '#B8862B'
const MUT = '#7A736A'
const LIGNE = 'rgba(34,34,34,.1)'
/** Le vert de l'entrée « Questionnaires » du rail (celui du badge « 📝 Nouveau »). */
const VERT_Q = '#1A6629'

export type LigneCand = { c: Candidate; idx: number; motif: MotifATraiter | null }
export type Portee = 'atraiter' | 'nouveaux' | 'questionnaires' | 'vivants' | 'dormants' | 'tous' | 'arretes'
/** Questionnaires par lieu : chaque dossier OUVERT du lieu et ce qu'il a rempli. */
export type FormsLieu = {
  k: string; label: string
  fiches: { idx: number; nom: string; etape: number; nouveau: boolean; reponses: { formId: number; nom: string; ms: number }[] }[]
}

const phaseDe = (i: number, phases: Phase[]): Phase | null => {
  let p: Phase | null = null
  for (const ph of phases) if (ph.start <= i) p = ph
  return p
}
export const initialesDe = (nom: string) => nom.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]?.toUpperCase() ?? '').join('')

const champ: React.CSSProperties = { border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#fff', color: '#1C1A17', minWidth: 0 }
const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const icone: React.CSSProperties = { flex: '0 0 auto', width: 32, height: 31, border: '1px solid transparent', borderRadius: 8, background: '#EDE7DE', color: '#1C1A17', fontSize: 14, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }

/** Pastille d'étape « 3/14 » à la couleur de la phase — largeur fixe (règle client). */
export function BadgeEtape({ i, N, phases, gris }: { i: number; N: number; phases: Phase[]; gris?: boolean }) {
  const col = gris ? '#B8B2A8' : phaseDe(i, phases)?.color ?? ACCENT
  return <span style={{ display: 'inline-block', width: 44, flex: '0 0 auto', textAlign: 'center', fontSize: '10.5px', fontWeight: 400, background: col, color: phaseInk(col), borderRadius: 6, padding: '2px 0' }}>{i + 1}/{N}</span>
}

export function VueCandidats(p: {
  lignes: LigneCand[]
  selection: number | null
  onOuvrir: (idx: number) => void
  stages: Stage[]; phases: Phase[]
  portee: Portee; onPortee: (p: Portee) => void; compteurs: Record<Portee, number>
  lieux: { k: string; label: string; n: number }[]; lieuFiltre: string; onLieu: (k: string) => void
  cherche: string; onCherche: (t: string) => void
  etapeFiltre: number | null; onEtape: (i: number | null) => void
  onNouveau: () => void
  onEcrire: (fiches: Candidate[]) => void
  /** « Renvoyer l'étape 1 » (e-mail + SMS) aux dossiers ouverts du lieu choisi. */
  onRenvoyerEtape1?: () => void
  onTableau: () => void
  /** Bandeau du 1er e-mail (dossiers de la 1re étape sans rien reçu, e-mails revenus). */
  bandeau: { rien: number; revenus: number; onVoir: () => void; onEnvoyer: () => void } | null
  /** Onglet « Nouveaux » : l'envoi groupé du 1er e-mail, en tête de la liste. */
  barreNouveaux: { envoyer: number; onEnvoyer: () => void } | null
  filtreMail: boolean; onFiltreMail: (v: boolean) => void
  /** Le lieu, court (« Tubize ») — seule 2e ligne de chaque candidat. */
  lieuCourt: (c: Candidate) => string
  /** Le lieu visé, pour son badge de langue (FR, NL, FR · NL, DE). */
  lieuLangue?: (c: Candidate) => { cp?: string | null; nom: string } | null
  estNouveau: (c: Candidate) => boolean
  detail: React.ReactNode
  /** Le volet de droite porte la fiche (pas de marge, pas de défilement à lui). */
  detailFiche: boolean
  /** Entrée verte « Questionnaires » du rail : à lire / tous les remplis (30 jours), et ce que chacun a rempli. */
  quest?: { vue: 'alire' | 'tous'; onVue: (v: 'alire' | 'tous') => void; n: { alire: number; tous: number }; info: (c: Candidate) => { nom: string; quand: string } | null }
}) {
  const [aide, setAide] = useState(false)
  const N = p.stages.length
  const nouveaux = p.portee === 'nouveaux'
  const quest = p.portee === 'questionnaires' ? p.quest ?? null : null
  // Séparateurs : par étape (la liste est classée ainsi), sauf « À traiter »
  // (une file) et « Nouveaux » (tous à l'étape 1 : par geste à faire).
  const groupeDe = (c: Candidate): string => nouveaux ? (groupeNouveau(c) ?? '') : String(clamp(c.stageIdx, N))
  const titreGroupe = (g: string): string => nouveaux ? GROUPES_NOUVEAU[g as keyof typeof GROUPES_NOUVEAU]?.label ?? '' : `Étape ${+g + 1} · ${p.stages[+g]?.name ?? ''}`
  const groupes = p.portee !== 'atraiter' && !quest
  const parGroupe = new Map<string, number>()
  if (groupes) for (const l of p.lignes) { const g = groupeDe(l.c); parGroupe.set(g, (parGroupe.get(g) ?? 0) + 1) }
  let derniere = ''
  return (
    <div className="crm-volets">
      <section className="crm-vliste" aria-label="Liste des candidats">
        <div style={{ padding: '14px 14px 10px', borderBottom: `1px solid ${LIGNE}` }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10 }}>
            {nouveaux
              ? <h1 style={{ margin: 0, fontSize: 18, fontWeight: 400, color: OR }}>✦ Nouveaux</h1>
              : quest
                ? <h1 style={{ margin: 0, fontSize: 18, fontWeight: 400, color: VERT_Q }}>Questionnaires</h1>
                : <h1 style={{ margin: 0, fontSize: 18, fontWeight: 400 }}>Candidats</h1>}
            <span style={{ fontSize: '12px', color: MUT }}>{p.lignes.length}</span>
            <button type="button" onClick={() => setAide((v) => !v)} aria-expanded={aide} title="Comment lire cette liste ?"
              style={{ width: 22, height: 22, borderRadius: '50%', border: '1px solid rgba(34,34,34,.2)', background: aide ? '#1C1A17' : '#fff', color: aide ? '#fff' : MUT, fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>?</button>
            <button type="button" onClick={p.onNouveau} style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 13px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>+ Candidat</button>
          </div>
          {aide && (
            <div style={{ background: '#FBF9F5', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '10px 12px', marginBottom: 10, fontSize: '12px', lineHeight: 1.55, color: '#5C5852' }}>
              <b>Chaque ligne</b> : le candidat et son lieu ; ce qu'il attend se lit sur sa fiche.<br />
              <b>À droite</b> : son étape (« 3/14 »), à la couleur de la phase (Précontrat, Contrat, Formation). <span style={{ background: '#E38A3C', color: '#fff', borderRadius: 4, padding: '0 5px', fontWeight: 400, fontSize: '10.5px' }}>Nouveau</span> : arrivé il y a moins de 7 jours, aucun e-mail encore parti.<br />
              <b>À traiter</b> : ceux qui attendent un geste. <b>En cours</b> : tous les autres dossiers vivants, le plus avancé en haut.<br />
              <b style={{ color: OR }}>✦ Nouveaux</b> (menu) : les dossiers de la 1re étape que le premier e-mail n'a pas encore atteints — à envoyer, revenu, ou sans adresse.
            </div>
          )}
          <input value={p.cherche} onChange={(e) => p.onCherche(e.target.value)} placeholder="🔍 Nom, e-mail, téléphone, note…" aria-label="Chercher un candidat"
            style={{ ...champ, width: '100%', boxSizing: 'border-box', marginBottom: 8, background: '#FBF9F5' }} />
          {quest && (
            <div style={{ display: 'flex', gap: 6, marginBottom: 8 }}>
              {(['alire', 'tous'] as const).map((k) => {
                const on = quest.vue === k
                return (
                  <button key={k} type="button" onClick={() => quest.onVue(k)} aria-pressed={on}
                    title={k === 'alire' ? 'Questionnaires remplis, et rien n’a bougé sur le dossier depuis — le plus récent en haut. Un dossier en sort au premier geste : appel consigné, note, e-mail, étape.' : 'Tous les questionnaires remplis ces 30 derniers jours, dossiers ouverts'}
                    style={{ flex: '1 1 0', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 6, border: '1px solid ' + (on ? VERT_Q : 'transparent'), background: on ? VERT_Q : '#EDE7DE', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '6px 8px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                    {k === 'alire' ? 'À lire' : 'Tous les remplis'}
                    <span style={{ fontSize: '11px', borderRadius: 6, padding: '0 6px', background: on ? 'rgba(255,255,255,.25)' : '#fff', color: on ? '#fff' : MUT }}>{quest.n[k]}</span>
                  </button>
                )
              })}
            </div>
          )}
          {/* Les deux listes qu'on travaille, en puces ; les autres derrière « Plus ». */}
          {!quest && <div style={{ display: 'flex', gap: 6, marginBottom: 8 }}>
            {(['atraiter', 'vivants'] as const).map((k) => {
              const on = p.portee === k
              const rouge = k === 'atraiter' && p.compteurs.atraiter > 0
              return (
                <button key={k} type="button" onClick={() => p.onPortee(k)} aria-pressed={on}
                  title={k === 'atraiter' ? 'Ceux qui attendent un geste de votre part, le plus urgent en haut' : 'Les dossiers vivants, le plus avancé en haut'}
                  style={{ flex: '1 1 0', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 6, border: '1px solid ' + (on ? ACCENT : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '6px 8px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                  {k === 'atraiter' ? 'À traiter' : 'En cours'}
                  <span style={{ fontSize: '11px', fontWeight: 400, borderRadius: 8, padding: '0 6px', background: on ? 'rgba(255,255,255,.22)' : rouge ? '#9B2C2C' : '#fff', color: on || rouge ? '#fff' : MUT }}>{p.compteurs[k]}</span>
                </button>
              )
            })}
            <select value={p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux || quest ? '' : p.portee} onChange={(e) => { if (e.target.value) p.onPortee(e.target.value as Portee) }} aria-label="Autres listes"
              style={{ ...champ, flex: '1 1 0', fontWeight: 400, color: p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux ? MUT : ACCENT, borderColor: p.portee === 'atraiter' || p.portee === 'vivants' || nouveaux ? 'rgba(34,34,34,.16)' : ACCENT }}>
              <option value="">Plus…</option>
              <option value="dormants">Dormants · sans nouvelles ({p.compteurs.dormants})</option>
              <option value="tous">Tous ({p.compteurs.tous})</option>
              <option value="arretes">Arrêtés ({p.compteurs.arretes})</option>
            </select>
          </div>}
          <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
            <select value={p.lieuFiltre} onChange={(e) => p.onLieu(e.target.value)} aria-label="Lieu" style={{ ...champ, flex: '1 1 auto' }}>
              <option value="">Tous les lieux</option>
              {p.lieux.map((l) => <option key={l.k} value={l.k}>{l.label} ({l.n})</option>)}
            </select>
            {p.lignes.length > 0 && <button type="button" style={icone} onClick={() => p.onEcrire(p.lignes.map((l) => l.c))} title={`Écrire (e-mail ou SMS) aux ${p.lignes.length} de la liste affichée — les sans-adresse sont nommés avant l'envoi`} aria-label={`Écrire aux ${p.lignes.length}`}>✉</button>}
            {p.onRenvoyerEtape1 && <button type="button" style={icone} onClick={p.onRenvoyerEtape1} title="Renvoyer l'étape 1 (e-mail + SMS) aux dossiers ouverts de ce lieu — aperçu d'abord" aria-label="Renvoyer l'étape 1">↻</button>}
            <button type="button" style={icone} onClick={p.onTableau} title="Vue tableau : l'ancienne liste avec toutes ses colonnes" aria-label="Vue tableau">⊞</button>
          </div>
          {(p.etapeFiltre != null || p.filtreMail) && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 8, flexWrap: 'wrap' }}>
              {p.etapeFiltre != null && (
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, background: '#F6EEEE', color: ACCENT, borderRadius: 7, padding: '2px 4px 2px 8px', fontSize: '11.5px', fontWeight: 400 }}>
                  Étape {p.etapeFiltre + 1} · {p.stages[p.etapeFiltre]?.name}
                  <button type="button" onClick={() => p.onEtape(null)} aria-label="Toutes les étapes" style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: '0 2px' }}>×</button>
                </span>
              )}
              {p.filtreMail && (
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, background: '#FBEEEF', color: '#9B2C2C', borderRadius: 7, padding: '2px 4px 2px 8px', fontSize: '11.5px', fontWeight: 400 }}>
                  1er e-mail jamais parti ou revenu
                  <button type="button" onClick={() => p.onFiltreMail(false)} aria-label="Retirer ce filtre" style={{ border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: '0 2px' }}>×</button>
                </span>
              )}
            </div>
          )}
        </div>
        {p.barreNouveaux && p.barreNouveaux.envoyer > 0 && (
          <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', background: '#FBF4E4', borderBottom: '1px solid rgba(184,134,43,.3)', fontSize: '12px', color: '#7A5A1C' }}>
            <span style={{ flex: 1, lineHeight: 1.4 }}>✉ <b>{p.barreNouveaux.envoyer} sans 1er e-mail</b></span>
            <button type="button" onClick={p.barreNouveaux.onEnvoyer} style={{ border: 'none', background: OR, color: '#fff', borderRadius: 8, padding: '4px 11px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Envoyer — aperçu d'abord</button>
          </div>
        )}
        {p.bandeau && (p.bandeau.rien > 0 || p.bandeau.revenus > 0) && (
          <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', ...(p.bandeau.rien > 0 ? { background: '#FBF4E4', borderBottom: '1px solid rgba(184,134,43,.3)', color: '#7A5A1C' } : { background: '#FBEEEF', borderBottom: '1px solid rgba(155,44,44,.2)', color: '#9B2C2C' }), fontSize: '12px' }}>
            <span style={{ flex: 1, lineHeight: 1.4 }}>✉ {p.bandeau.rien > 0 && <b>{p.bandeau.rien} sans 1er e-mail</b>}{p.bandeau.rien > 0 && p.bandeau.revenus > 0 && ' · '}{p.bandeau.revenus > 0 && <b>{p.bandeau.revenus} revenu{p.bandeau.revenus > 1 ? 's' : ''}</b>}</span>
            <button type="button" onClick={p.bandeau.onVoir} style={{ ...lien, color: p.bandeau.rien > 0 ? '#7A5A1C' : '#9B2C2C' }}>Voir</button>
            {p.bandeau.rien > 0 && <button type="button" onClick={p.bandeau.onEnvoyer} style={{ border: 'none', background: OR, color: '#fff', borderRadius: 8, padding: '4px 10px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Envoyer</button>}
          </div>
        )}
        <div className="crm-vliste-corps">
          {p.lignes.length === 0 && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>{p.cherche.trim() ? `Personne ne correspond à « ${p.cherche.trim()} ».` : p.portee === 'atraiter' ? 'Rien à traiter — tout est à jour.' : nouveaux ? '✓ Le premier e-mail est parti à tous les nouveaux.' : quest ? (quest.vue === 'alire' ? '✓ Aucun questionnaire à lire.' : 'Aucun questionnaire rempli ces 30 derniers jours.') : 'Aucun dossier ici.'}</div>}
          {p.lignes.map((l) => {
            const { c } = l
            const i = clamp(c.stageIdx, N)
            const gr = groupeDe(c)
            const sep = groupes && gr !== derniere
            derniere = gr
            const lieu = p.lieuCourt(c)
            const qi = quest ? quest.info(c) : null
            const on = p.selection === l.idx
            return (
              <div key={l.idx}>
                {sep && (nouveaux
                  ? <div className="crm-vsep" style={{ color: '#7A5A1C', background: '#FBF4E4' }}><span>{titreGroupe(gr)}</span><span style={{ marginLeft: 'auto' }}>{parGroupe.get(gr)}</span></div>
                  : <button type="button" className="crm-vsep crm-vsep-btn" onClick={() => p.onEtape(+gr)} title={`Entonnoir de l'étape ${+gr + 1} : où en sont ses dossiers, qui bloque, le geste de groupe`}>
                      <span>{titreGroupe(gr)}</span><span style={{ marginLeft: 'auto' }}>{parGroupe.get(gr)}</span>
                    </button>)}
                <button type="button" onClick={() => p.onOuvrir(l.idx)} className={'crm-vit' + (on ? ' crm-vit-on' : '')} aria-current={on || undefined}>
                  {/* Une seule couleur porte un sens sur la ligne : celle de l'étape, à droite. */}
                  <span style={{ width: 32, height: 32, borderRadius: '50%', background: on ? (quest ? VERT_Q : '#8D1D2C') : '#E6E0D8', color: on ? '#fff' : '#5C5852', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '11px', fontWeight: 400, flex: '0 0 auto' }}>{initialesDe(c.name)}</span>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: estFerme(c) ? MUT : '#1C1A17' }}>{c.name}</span>
                    <span title={qi ? `${lieu} · ${qi.nom}` : lieu} style={{ display: 'block', fontSize: '11.5px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: MUT }}>{qi ? `${lieu} · ${qi.nom}` : lieu}</span>
                  </span>
                  {/* Colonne FIXE : quand le questionnaire a été rempli. */}
                  {quest && <span style={{ flex: '0 0 auto', width: 78, textAlign: 'right', fontSize: '11px', color: VERT_Q, whiteSpace: 'nowrap' }}>{qi?.quand ?? ''}</span>}
                  {/* Colonne FIXE : la langue du lieu visé. */}
                  <span style={{ flex: '0 0 auto', width: 46, display: 'inline-flex', justifyContent: 'center' }}>{(() => { const x = p.lieuLangue?.(c); return x ? <BadgeLangue cp={x.cp} nom={x.nom} /> : null })()}</span>
                  {/* Colonne FIXE : l'étape, et « Nouveau » dessous (règle client : badges alignés). */}
                  <span style={{ flex: '0 0 auto', width: 50, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 3 }}>
                    <BadgeEtape i={i} N={N} phases={p.phases} gris={estFerme(c)} />
                    {p.estNouveau(c) && <span style={{ width: 50, textAlign: 'center', fontSize: '9.5px', fontWeight: 400, background: '#E38A3C', color: '#fff', borderRadius: 4, padding: '1px 0' }}>Nouveau</span>}
                    {/* Archivé faute de mouvement (client, 02/01/2027) : dans la MÊME colonne fixe que « Nouveau »
                        (règle des badges alignés), gris et non bordeaux — ce n'est pas un arrêt décidé, et
                        « Réactiver » le défait. Un dossier arrêté à la main ne le porte pas. */}
                    {!c.closed && c.autoArchived && <span title="Archivé automatiquement : aucun mouvement depuis trois mois. « Réactiver » le ramène dans « En cours »." style={{ width: 50, textAlign: 'center', fontSize: '9.5px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A', borderRadius: 4, padding: '1px 0' }}>Archivé</span>}
                  </span>
                </button>
              </div>
            )
          })}
        </div>
      </section>
      <section className={'crm-vdetail crm-vdetail-large' + (p.detailFiche ? ' crm-vdetail-fiche' : '')}>{p.detail}</section>
    </div>
  )
}

/**
 * Le volet de droite quand aucun candidat n'est choisi : les questionnaires
 * remplis, par localisation (client, oct. 2026 : « le plus important » ; puis
 * « retire Commencer ici, Où en sont les dossiers ouverts et Localisations »).
 * L'entonnoir d'une étape s'ouvre depuis son séparateur dans la liste.
 */
export function VueEnsemble({ stages, phases, formsLieux, onFiltrerLieu, onReponses }: {
  stages: Stage[]; phases: Phase[]
  formsLieux: FormsLieu[]
  onFiltrerLieu: (k: string) => void
  /** Un clic sur une personne : sa fiche ET ses réponses à ce questionnaire. */
  onReponses: (idx: number, formId: number) => void
}) {
  return (
    <div className="crm-ens" style={{ padding: '22px 24px 40px' }}>
      <h2 style={{ margin: '0 0 18px', fontSize: 20 }}>Vue d'ensemble</h2>
      <QuestionnairesParLieu lieux={formsLieux} N={stages.length} phases={phases} onReponses={onReponses} onFiltrerLieu={onFiltrerLieu} />
    </div>
  )
}

const jjmmMs = (ms: number) => { const d = new Date(ms); return `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}` }
const pctDe = (a: number, b: number) => b ? Math.round((a / b) * 100) : 0

/**
 * « Le plus important » de la vue d'ensemble (client, oct. 2026 : « la liste
 * de personnes qui ont rempli le formulaire par localisation et le % de
 * remplissage par total candidat ; le reste des données n'est pas grave »).
 * Une carte par lieu où quelqu'un a rempli : % et « x/y » en colonnes fixes,
 * puis les personnes (étape · nom · date ; un clic ouvre sa fiche ET ses
 * réponses, au questionnaire choisi ou au dernier rempli). Les lieux où personne n'a rempli
 * tiennent sur une ligne en dessous. Total = dossiers OUVERTS du lieu ;
 * « rempli » = une réponse à son adresse (au questionnaire choisi, ou à l'un
 * d'eux) — la même lecture que le badge « Formulaire » du Parcours.
 */
function QuestionnairesParLieu({ lieux, N, phases, onReponses, onFiltrerLieu }: {
  lieux: FormsLieu[]; N: number; phases: Phase[]
  onReponses: (idx: number, formId: number) => void
  onFiltrerLieu: (k: string) => void
}) {
  const [formSel, setFormSel] = useState(0)
  // Les questionnaires remplis par au moins un dossier ouvert, le plus rempli d'abord.
  const parForm = new Map<number, { nom: string; n: number }>()
  for (const l of lieux) for (const f of l.fiches) for (const r of f.reponses) {
    const e = parForm.get(r.formId) ?? { nom: r.nom || `Questionnaire n° ${r.formId}`, n: 0 }
    e.n++; parForm.set(r.formId, e)
  }
  const forms = [...parForm.entries()].sort((a, b) => b[1].n - a[1].n)
  const sel = formSel && parForm.has(formSel) ? formSel : 0
  const retenue = (rs: FormsLieu['fiches'][number]['reponses']) => {
    const l = sel ? rs.filter((r) => r.formId === sel) : rs
    return l.length ? l.reduce((a, b) => (b.ms > a.ms ? b : a)) : null
  }
  const lignes = lieux.map((l) => {
    const remplis = l.fiches.map((f) => ({ f, r: retenue(f.reponses) }))
      .filter((x): x is { f: typeof x.f; r: NonNullable<typeof x.r> } => x.r != null)
      .sort((a, b) => b.f.etape - a.f.etape || b.r.ms - a.r.ms)
    return { ...l, total: l.fiches.length, remplis }
  })
  const total = lignes.reduce((a, l) => a + l.total, 0)
  const faits = lignes.reduce((a, l) => a + l.remplis.length, 0)
  const avec = lignes.filter((l) => l.remplis.length).sort((a, b) => b.remplis.length - a.remplis.length || pctDe(b.remplis.length, b.total) - pctDe(a.remplis.length, a.total) || a.label.localeCompare(b.label, 'fr'))
  const sans = lignes.filter((l) => !l.remplis.length && l.total).sort((a, b) => b.total - a.total || a.label.localeCompare(b.label, 'fr'))
  const couleurPct = (p: number) => p >= 50 ? '#1A6629' : p >= 20 ? '#9A5B00' : '#9B2C2C'
  const fondPct = (p: number) => p >= 50 ? '#E3F1E5' : p >= 20 ? '#FFF4E0' : '#F8E5E5'
  const pctBadge = (p: number): React.CSSProperties => ({ width: 48, flex: '0 0 auto', textAlign: 'center', fontSize: '11.5px', fontWeight: 400, background: fondPct(p), color: couleurPct(p), borderRadius: 6, padding: '2px 0' })
  const ratio: React.CSSProperties = { width: 52, flex: '0 0 auto', textAlign: 'right', fontSize: '12px', fontWeight: 400, color: '#5C5852' }
  const pTot = pctDe(faits, total)
  return (
    <div className="crm-ens-forms" style={{ background: '#fff', border: '1px solid rgba(26,102,41,.3)', borderRadius: 12, padding: '14px 16px', marginBottom: 16 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 10 }}>
        <span style={{ fontSize: 15, fontWeight: 400, color: '#1A6629' }}
          title="Par localisation : les candidats (dossiers ouverts) qui ont rempli le questionnaire, et leur part dans le total du lieu. Un candidat sans e-mail sur sa fiche ne peut pas être rattaché à ses réponses.">
          📝 Questionnaires remplis
        </span>
        <span style={pctBadge(pTot)}>{pTot} %</span>
        <span style={{ fontSize: '12.5px', fontWeight: 400, color: '#5C5852' }}>{faits} / {total} candidats</span>
        {forms.length > 1 && (
          <select value={sel} onChange={(e) => setFormSel(Number(e.target.value))} aria-label="Questionnaire"
            style={{ ...champ, marginLeft: 'auto', maxWidth: 300 }}>
            <option value={0}>Tous les questionnaires</option>
            {forms.map(([id, f]) => <option key={id} value={id}>{f.nom} ({f.n})</option>)}
          </select>
        )}
      </div>
      {total === 0 ? <div style={{ fontSize: '12.5px', color: MUT }}>Aucun dossier ouvert.</div> : !avec.length ? (
        <div style={{ fontSize: '12.5px', color: MUT }}>Personne n'a encore rempli{sel ? ' ce questionnaire' : ' de questionnaire'}.</div>
      ) : (
        <div className="crm-ens-forms-grille" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(290px, 1fr))', gap: 12 }}>
          {avec.map((l) => {
            const p = pctDe(l.remplis.length, l.total)
            return (
              <div key={l.k} style={{ border: `1px solid ${LIGNE}`, borderRadius: 11, padding: '9px 11px 6px', background: '#FFFFFF' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <button type="button" onClick={() => onFiltrerLieu(l.k)} title={`Afficher les candidats de ${l.label} dans la liste`}
                    style={{ flex: '1 1 auto', minWidth: 0, border: 'none', background: 'none', padding: 0, textAlign: 'left', fontFamily: 'inherit', fontSize: '13px', fontWeight: 400, color: '#1C1A17', cursor: 'pointer', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {l.label}
                  </button>
                  <span style={ratio}>{l.remplis.length}/{l.total}</span>
                  <span style={pctBadge(p)}>{p} %</span>
                </div>
                <div style={{ height: 4, borderRadius: 2, background: 'rgba(34,34,34,.08)', margin: '6px 0 4px', overflow: 'hidden' }}>
                  <div style={{ height: '100%', width: `${p}%`, background: couleurPct(p) }} />
                </div>
                {l.remplis.map(({ f, r }) => (
                  <button key={f.idx} type="button" onClick={() => onReponses(f.idx, r.formId)}
                    title={`Voir les réponses de ${f.nom} — « ${r.nom || `Questionnaire n° ${r.formId}`} » rempli le ${new Date(r.ms).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })}${f.nouveau ? ' · nouveau : rien n’a bougé sur le dossier depuis' : ''}`}
                    style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', border: 'none', borderTop: `1px solid ${LIGNE}`, background: 'none', padding: '5px 0', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left', color: '#1C1A17' }}>
                    <BadgeEtape i={f.etape} N={N} phases={phases} />
                    <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: '12.5px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{f.nom}</span>
                    <span style={{ width: 62, flex: '0 0 auto', textAlign: 'center' }}>{f.nouveau && <span style={{ display: 'inline-block', width: 62, fontSize: '10px', fontWeight: 400, background: '#1A6629', color: '#fff', borderRadius: 6, padding: '2px 0' }}>Nouveau</span>}</span>
                    <span style={{ width: 40, flex: '0 0 auto', textAlign: 'right', fontSize: '11.5px', color: MUT }}>{jjmmMs(r.ms)}</span>
                  </button>
                ))}
              </div>
            )
          })}
        </div>
      )}
      {avec.length > 0 && sans.length > 0 && (
        <div style={{ marginTop: 10, fontSize: '12px', color: MUT, lineHeight: 1.9 }}>
          <span style={{ fontWeight: 400, color: '#9B2C2C', marginRight: 6 }}>0 % :</span>
          {sans.map((l, k) => (
            <span key={l.k}>
              {k > 0 && ' · '}
              <button type="button" onClick={() => onFiltrerLieu(l.k)} title={`Afficher les candidats de ${l.label} dans la liste`}
                style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '12px', color: '#5C5852', cursor: 'pointer' }}>
                {l.label} <b>0/{l.total}</b>
              </button>
            </span>
          ))}
        </div>
      )}
    </div>
  )
}
