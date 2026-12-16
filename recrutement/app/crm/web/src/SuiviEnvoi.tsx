import type { AgenceSuivi, SuiviEnvoi } from './api'

/*
 * Suivi des e-mails aux agences (client, 7 nov. 2026 : options 2 et 3 combinées, maquette validée
 * « ok code ») : la brochure en LIEN personnel au lieu du PDF joint (chaque ouverture est notée
 * sur la fiche de l'agence) et la demande d'accusé de lecture. Le même bloc dans l'Envoi des Agences
 * et dans l'étape 3 de l'Assistant expansion ; choix retenu sur le poste (lireSuiviEnvoi).
 */

function Interrupteur({ on, onChange, label }: { on: boolean; onChange: (v: boolean) => void; label: string }) {
  return (
    <button type="button" role="switch" aria-checked={on} aria-label={label} onClick={() => onChange(!on)}
      style={{ flex: '0 0 auto', width: 46, height: 27, borderRadius: 999, border: 0, padding: 3, cursor: 'pointer', background: on ? '#8D1D2C' : '#D9D2C8', display: 'flex', justifyContent: on ? 'flex-end' : 'flex-start' }}>
      <span style={{ width: 21, height: 21, borderRadius: '50%', background: '#fff', display: 'block' }} />
    </button>
  )
}

export function BlocSuiviEnvoi({ valeur, onChange, brochure }: { valeur: SuiviEnvoi; onChange: (v: SuiviEnvoi) => void; brochure: boolean }) {
  const ligne = (on: boolean, set: (v: boolean) => void, titre: string, tip: string, etat: string, grise = false) => (
    <div style={{ display: 'flex', alignItems: 'center', gap: 12, opacity: grise ? .5 : 1 }}>
      <Interrupteur on={on} onChange={grise ? () => undefined : set} label={titre} />
      <span style={{ flex: '1 1 auto', fontSize: '13px' }} title={tip}>{titre}</span>
      <span style={{ width: 132, flex: '0 0 auto', textAlign: 'center', fontSize: '11.5px', color: '#5C5852', background: '#EDE7DE', borderRadius: 6, padding: '3px 0' }}>{etat}</span>
    </div>
  )
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      {ligne(valeur.lien && brochure, (v) => onChange({ ...valeur, lien: v }), 'Brochure en lien « Voir la brochure »',
        brochure ? 'Un lien personnel par contact, dans sa langue, au lieu du PDF joint : la fiche de l’agence note chaque ouverture de la brochure (les ouvertures automatiques des antivirus ne comptent pas).' : 'Cochez « Joindre la brochure » pour l’envoyer en lien.',
        !brochure ? 'Pas de brochure' : valeur.lien ? 'Lien suivi' : 'Pièce jointe PDF', !brochure)}
      {ligne(valeur.accuse, (v) => onChange({ ...valeur, accuse: v }), 'Demander un accusé de lecture',
        'La messagerie de l’agence lui propose de renvoyer un accusé de lecture ; elle peut refuser. « Pas d’accusé » ne veut donc pas dire « pas lu ».',
        valeur.accuse ? 'Demandé' : 'Pas demandé')}
    </div>
  )
}

const jm = (d: string) => (d ? `${d.slice(8, 10)}/${d.slice(5, 7)}` : '')
const hm = (d: string) => (d.length >= 16 ? d.slice(11, 16) : '')
export const VERT = { c: '#3F7A52', bg: '#E6F0E8' }
export const OR = { c: '#7A5207', bg: '#F6E7CE' }
export const PALE = { c: '#B8B2A8', bg: '#FBF9F5' }
const GRIS = { c: '#5C5852', bg: '#EDE7DE' }

/** Badge « Accusé » d'un envoi (colonne fixe de 118 px). */
export function badgeAccuse(s: AgenceSuivi | null | undefined): { texte: string; tip: string; c: string; bg: string } {
  if (!s) return { texte: '—', tip: '', ...PALE }
  if (s.luLe) return { texte: `Lu ${jm(s.luLe)} ${hm(s.luLe)}`, tip: 'Accusé de lecture renvoyé par sa messagerie', ...VERT }
  if (s.accuse) return { texte: 'Pas d’accusé', tip: 'Accusé demandé, pas reçu : pas encore lu, ou refusé par le destinataire', ...PALE }
  return { texte: 'Non demandé', tip: 'Pas d’accusé de lecture demandé pour cet envoi', ...PALE }
}

/** Badge « Brochure » d'un envoi (colonne fixe de 150 px). */
export function badgeBrochure(s: AgenceSuivi | null | undefined): { texte: string; tip: string; c: string; bg: string } {
  if (!s) return { texte: '—', tip: '', ...PALE }
  if (!s.lien) return { texte: 'Jointe (PDF)', tip: 'Brochure envoyée en pièce jointe : ses ouvertures ne se voient pas', ...GRIS }
  const n = s.ouvertures + s.telechargements
  if (n > 0) return { texte: `Ouverte ${n}× · ${jm(s.derniereOuv)}`, tip: `${s.ouvertures} ouverture${s.ouvertures > 1 ? 's' : ''} de la page, ${s.telechargements} téléchargement${s.telechargements > 1 ? 's' : ''} · dernière le ${jm(s.derniereOuv)} à ${hm(s.derniereOuv)}`, ...VERT }
  const jours = (Date.now() - new Date(s.envoyeLe.replace(' ', 'T')).getTime()) / 864e5
  return { texte: 'Pas ouverte', tip: `Lien envoyé le ${jm(s.envoyeLe)}, jamais ouvert`, ...(jours >= 3 ? OR : PALE) }
}

/**
 * Fiche d'une agence : « Suivi des envois » — le dernier e-mail envoyé, l'accusé de lecture, les
 * ouvertures de la brochure, la première réponse ; puis chaque évènement (accusé, ouverture,
 * téléchargement). Rien quand l'agence n'a jamais reçu d'envoi suivi.
 */
export function SuiviAgence({ contacts, evts, mails, carte, kick }: {
  contacts: { id: number; prenom: string; nom: string; email: string; suivi?: AgenceSuivi | null }[]
  evts: { sorte: 'lu' | 'page' | 'pdf'; le: string; email: string; objet: string; contact: string }[]
  mails: { sens: 'entrant' | 'sortant'; le: string }[]
  carte: React.CSSProperties; kick: React.CSSProperties
}) {
  const suivis = contacts.map((c) => c.suivi).filter((s): s is AgenceSuivi => !!s)
  if (!suivis.length) return null
  const dernier = suivis.reduce((a, b) => (b.envoyeLe > a.envoyeLe ? b : a))
  const lu = suivis.filter((s) => s.luLe).sort((a, b) => b.luLe.localeCompare(a.luLe))[0]
  const luPar = lu ? contacts.find((c) => c.suivi === lu) : undefined
  const ouv = suivis.reduce((n, s) => n + s.ouvertures + s.telechargements, 0)
  const derniereOuv = suivis.map((s) => s.derniereOuv).filter(Boolean).sort().pop() || ''
  const avecLien = suivis.some((s) => s.lien)
  const reponse = mails.filter((m) => m.sens === 'entrant' && m.le > dernier.envoyeLe).map((m) => m.le).sort()[0] || ''
  const tuile = (titre: string, valeur: string, sous: string, couleur: string) => (
    <div style={{ border: '1px solid #E6E0D8', borderRadius: 10, padding: '10px 12px', minWidth: 0 }}>
      <div style={{ fontSize: '10.5px', color: '#7A736A', textTransform: 'uppercase', letterSpacing: '.06em' }}>{titre}</div>
      <div style={{ fontSize: 22, fontWeight: 700, marginTop: 4, color: couleur, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{valeur}</div>
      <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{sous}</div>
    </div>
  )
  const SORTE = { lu: 'Accusé de lecture', page: 'Brochure ouverte', pdf: 'Brochure téléchargée' } as const
  return (
    <div style={carte}>
      <p style={{ ...kick, marginBottom: 8 }} title="Le dernier envoi aux contacts de l’agence : accusé de lecture (si sa messagerie l’a renvoyé) et ouvertures de la brochure en lien">Suivi des envois</p>
      <div className="crm-ag-suivi" style={{ display: 'grid', gridTemplateColumns: 'repeat(4, minmax(0, 1fr))', gap: 10 }}>
        {tuile('E-mail envoyé', jm(dernier.envoyeLe), hm(dernier.envoyeLe), '#1C1A17')}
        {tuile('Accusé de lecture', lu ? `Lu ${jm(lu.luLe)}` : '—', lu ? `${hm(lu.luLe)}${luPar ? ' · ' + [luPar.prenom, luPar.nom].filter(Boolean).join(' ') : ''}` : suivis.some((s) => s.accuse) ? 'demandé, pas reçu' : 'non demandé', lu ? VERT.c : PALE.c)}
        {tuile('Brochure', !avecLien ? 'Jointe' : ouv ? `${ouv} ouverture${ouv > 1 ? 's' : ''}` : 'Pas ouverte', !avecLien ? 'en PDF : non suivie' : ouv ? `dernière ${jm(derniereOuv)} · ${hm(derniereOuv)}` : 'lien envoyé', ouv ? VERT.c : PALE.c)}
        {tuile('Réponse', reponse ? jm(reponse) : '—', reponse ? hm(reponse) : 'pas encore', reponse ? '#8D1D2C' : PALE.c)}
      </div>
      {evts.length > 0 && (
        <div style={{ marginTop: 10 }}>
          {evts.slice(0, 12).map((e, i) => (
            <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 0', borderTop: '1px solid #E6E0D8', fontSize: '12.5px' }}>
              <span style={{ width: 84, flex: '0 0 auto', color: '#7A736A', fontSize: '12px' }}>{jm(e.le)} {hm(e.le)}</span>
              <span style={{ width: 8, height: 8, flex: '0 0 auto', borderRadius: '50%', background: VERT.c }} />
              <span style={{ width: 140, flex: '0 0 auto', textAlign: 'center', fontSize: '11px', borderRadius: 6, padding: '3px 0', color: '#5C5852', background: '#EDE7DE' }}>{SORTE[e.sorte]}</span>
              <span style={{ flex: '1 1 auto', minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={e.objet}>{e.contact || e.email}{e.objet ? ` · ${e.objet}` : ''}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
