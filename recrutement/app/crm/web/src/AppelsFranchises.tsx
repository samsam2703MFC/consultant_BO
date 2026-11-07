import { useEffect, useState } from 'react'
import { lireAppelsFranchises, ajouterAppelsFranchises, envoyerAppelsFranchises, relancerAppelFranchise, retirerAppelFranchise, type FvEtat, type FvAppel } from './api'

/* Fiche → case « Appels aux franchisés » (client, 7 nov. 2026 : maquette 10 validée). Les franchisés proposés
 * au candidat, ce qui est parti, leur réponse ; « Envoyer les coordonnées » = au candidat (e-mail, SMS) et le
 * lien des deux questions à chaque franchisé. Serveur : lib/validation_franchises.php. */

const ACCENT = '#8D1D2C', SEC = '#5C5852', MUT = '#7A736A', FILET = '#E6E0D8', VERT = '#3F7A52', AMBRE = '#7A5207', ROUGE = '#B3261E'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const btn: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', color: SEC, borderRadius: 8, padding: '6px 10px', fontSize: 12.5, cursor: 'pointer', fontFamily: FONT }
const th: React.CSSProperties = { fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, fontWeight: 400, flex: '0 0 auto' }
const AVIS = { bon: { l: 'Très bon profil', c: VERT, bg: '#E6F0E9' }, creuser: { l: 'À creuser', c: AMBRE, bg: '#F6E7CE' }, reserve: { l: 'Réservé', c: ROUGE, bg: '#F6E2E0' } }
const jj = (s: string) => (s ? `${s.slice(8, 10)}/${s.slice(5, 7)}` : '')

export default function AppelsFranchises(p: { nom: string; aMail: boolean; aMobile: boolean; onMaj: (d: FvEtat) => void; onFermer: () => void; onFlash: (ok: boolean, t: string) => void }) {
  const [d, setD] = useState<FvEtat | null | 'erreur'>(null)
  const [choix, setChoix] = useState<Record<number, boolean>>({})
  const [ajout, setAjout] = useState(false)
  const [manuel, setManuel] = useState({ nom: '', tel: '', email: '', lieu: '', lang: 'fr' })
  const [mailC, setMailC] = useState(p.aMail)
  const [smsC, setSmsC] = useState(p.aMobile)
  const [aFr, setAFr] = useState(true)
  const [occupe, setOccupe] = useState(false)
  const [msg, setMsg] = useState('')
  const maj = (r: { d: FvEtat | null; erreur: string }) => {
    if (!r.d) { setMsg('⚠ ' + r.erreur); return false }
    setD(r.d); p.onMaj(r.d); setMsg(''); return true
  }
  useEffect(() => { void lireAppelsFranchises(p.nom).then((r) => { if (r.d) { setD(r.d); p.onMaj(r.d) } else setD('erreur') }) }, [p.nom])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); p.onFermer() } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [p])

  if (d === null || d === 'erreur') return (
    <Cadre nom={p.nom} onFermer={p.onFermer}><div style={{ padding: 20, color: d === 'erreur' ? ROUGE : MUT }}>{d === 'erreur' ? 'Les appels aux franchisés n’ont pas pu être lus.' : 'Lecture…'}</div></Cadre>
  )
  const oui = d.appels.filter((a) => a.appel === 'oui').length
  const dejaOpp = new Set(d.appels.map((a) => a.oppId).filter(Boolean))
  const proposables = d.franchises.filter((f) => !dejaOpp.has(f.oppId))
  const aEnvoyer = d.appels.filter((a) => !a.reponduLe)
  const ids = d.appels.filter((a) => choix[a.id] ?? !a.envoyeLe).map((a) => a.id)

  const ajouter = async (oppIds: number[], m?: typeof manuel) => {
    setOccupe(true)
    const ok = maj(await ajouterAppelsFranchises(p.nom, oppIds, m))
    setOccupe(false)
    if (ok && m) { setAjout(false); setManuel({ nom: '', tel: '', email: '', lieu: '', lang: 'fr' }) }
  }
  const envoyer = async () => {
    if (!ids.length) return
    setOccupe(true)
    const r = await envoyerAppelsFranchises({ prospect: p.nom, ids, mailCandidat: mailC, smsCandidat: smsC, franchises: aFr })
    setOccupe(false)
    if (!maj(r) || !r.d?.bilan) return
    const b = r.d.bilan
    const fr = Object.values(b.franchises ?? {})
    const partis = fr.filter((x) => x === 'sms' || x === 'email').length
    const bouts = [mailC ? `e-mail au candidat : ${b.candidatMail === 'envoye' ? 'parti' : b.candidatMail}` : '', smsC ? `SMS au candidat : ${b.candidatSms === 'envoye' ? 'parti' : b.candidatSms}` : '',
      aFr ? `lien aux franchisés : ${partis}/${fr.length}${partis < fr.length ? ` (${fr.filter((x) => x !== 'sms' && x !== 'email').join(', ')})` : ''}` : ''].filter(Boolean)
    const ok = (!mailC || b.candidatMail === 'envoye') && (!smsC || b.candidatSms === 'envoye') && (!aFr || partis === fr.length)
    p.onFlash(ok, bouts.join(' · '))
    setChoix({})
  }
  const relancer = async (a: FvAppel) => {
    setOccupe(true)
    const r = await relancerAppelFranchise(a.id)
    setOccupe(false)
    if (maj(r)) { const x = r.d?.bilan?.franchises?.[String(a.id)] ?? ''; p.onFlash(x === 'sms' || x === 'email', x === 'sms' || x === 'email' ? `${a.nom} relancé (${x === 'sms' ? 'SMS' : 'e-mail'}).` : `${a.nom} : ${x}.`) }
  }
  const retirer = async (a: FvAppel) => { if (window.confirm(`Retirer ${a.nom} de la liste ?`)) { setOccupe(true); maj(await retirerAppelFranchise(a.id)); setOccupe(false) } }

  const champ: React.CSSProperties = { fontFamily: FONT, fontSize: 13, border: `1px solid ${FILET}`, borderRadius: 8, padding: '7px 9px', minWidth: 0 }
  return (
    <Cadre nom={p.nom} onFermer={p.onFermer} badge={<span style={{ fontSize: 12, borderRadius: 6, padding: '4px 10px', background: oui >= d.requis ? '#E6F0E9' : '#F6E7CE', color: oui >= d.requis ? VERT : AMBRE }}>{oui} sur {d.requis} requis</span>}>
      <div style={{ padding: 18, display: 'flex', flexDirection: 'column', gap: 14 }}>
        <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden' }}>
          <div style={{ overflowX: 'auto' }}>
            <div style={{ minWidth: 820 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 14px', background: '#FBF9F5', borderBottom: `1px solid ${FILET}` }}>
                <span style={{ ...th, width: 22 }} />
                <span style={{ ...th, flex: '1 1 auto' }}>Franchisé · boutique</span>
                <span style={{ ...th, width: 110 }}>Envoyé</span>
                <span style={{ ...th, width: 110 }}>Appel</span>
                <span style={{ ...th, width: 240 }}>Avis du franchisé</span>
                <span style={{ ...th, width: 120 }} />
              </div>
              {d.appels.length === 0 && <div style={{ padding: 14, fontSize: 13, color: MUT }}>Aucun franchisé proposé.</div>}
              {d.appels.map((a) => {
                const av = a.avis ? AVIS[a.avis] : null
                return (
                  <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderTop: '1px solid rgba(34,34,34,.06)', fontSize: 13 }}>
                    <input type="checkbox" aria-label={`Inclure ${a.nom} dans l’envoi`} disabled={!!a.reponduLe} checked={!a.reponduLe && (choix[a.id] ?? !a.envoyeLe)} onChange={(e) => setChoix({ ...choix, [a.id]: e.target.checked })} style={{ width: 18, height: 18, flex: '0 0 auto', accentColor: ACCENT }} />
                    <div style={{ flex: '1 1 auto', minWidth: 0 }}>
                      <div>{a.nom}</div>
                      <div style={{ fontSize: 12, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{[a.lieu, a.tel, a.lang === 'nl' ? 'NL' : ''].filter(Boolean).join(' · ') || '—'}</div>
                    </div>
                    <span style={{ width: 110, flex: '0 0 auto', fontSize: 12, color: SEC }} title={a.franchiseLe ? `Lien au franchisé le ${jj(a.franchiseLe)} (${a.franchiseCanal === 'sms' ? 'SMS' : 'e-mail'})${a.relanceLe ? ` · relancé le ${jj(a.relanceLe)}` : ''}` : ''}>
                      {a.envoyeLe ? `candidat ${jj(a.envoyeLe)}` : '—'}{a.franchiseLe && <div style={{ fontSize: 11, color: MUT }}>lien {jj(a.relanceLe || a.franchiseLe)}</div>}
                    </span>
                    <span style={{ width: 110, flex: '0 0 auto' }}>
                      <span style={{ display: 'block', width: 100, textAlign: 'center', fontSize: 11, borderRadius: 6, padding: '3px 0', background: a.appel === 'oui' ? '#E6F0E9' : a.appel === 'non' ? '#F6E7CE' : '#EDE7DE', color: a.appel === 'oui' ? VERT : a.appel === 'non' ? AMBRE : SEC }}>
                        {a.appel === 'oui' ? `✓ ${jj(a.reponduLe)}` : a.appel === 'non' ? 'pas appelé' : 'pas encore'}</span>
                    </span>
                    <span style={{ width: 240, flex: '0 0 auto', fontSize: 12, color: SEC, minWidth: 0 }} title={a.mot}>
                      {av ? <><span style={{ fontSize: 11, borderRadius: 6, padding: '2px 7px', background: av.bg, color: av.c, marginRight: 6 }}>{av.l}</span>{a.mot && `« ${a.mot.length > 60 ? a.mot.slice(0, 57) + '…' : a.mot} »`}</> : a.mot ? `« ${a.mot.slice(0, 70)} »` : '—'}
                    </span>
                    <span style={{ width: 120, flex: '0 0 auto', display: 'flex', gap: 6, justifyContent: 'flex-end' }}>
                      {a.franchiseLe && !a.reponduLe && <button type="button" disabled={occupe} onClick={() => void relancer(a)} style={btn}>Relancer</button>}
                      {!a.reponduLe && <button type="button" disabled={occupe} onClick={() => void retirer(a)} aria-label={`Retirer ${a.nom}`} style={btn}>✕</button>}
                    </span>
                  </div>
                )
              })}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', padding: '10px 14px', borderTop: `1px solid ${FILET}` }}>
            {proposables.length > 0 && (
              <select value="" disabled={occupe} onChange={(e) => { const v = Number(e.target.value); if (v) void ajouter([v]) }} style={{ ...champ, maxWidth: 320 }} aria-label="Proposer un franchisé du réseau">
                <option value="">＋ Proposer un franchisé du réseau…</option>
                {proposables.map((f) => <option key={f.oppId} value={f.oppId}>{f.nom}{f.lieu ? ` — ${f.lieu}` : ''}{f.tel ? '' : ' (sans téléphone)'}</option>)}
              </select>
            )}
            {!proposables.length && !d.franchises.length && <span style={{ fontSize: 12, color: AMBRE }} title="Fiche de l’emplacement → bloc Réseau : propriétaire / exploitant, e-mail et téléphone (Type « Ouvert » ou boutique du Cockpit reliée)">Aucun franchisé du réseau n’a ses coordonnées sur la fiche de son emplacement.</span>}
            <button type="button" onClick={() => setAjout(!ajout)} style={btn}>{ajout ? 'Annuler' : '＋ Un autre franchisé'}</button>
          </div>
          {ajout && (
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', padding: '0 14px 12px' }}>
              <input placeholder="Nom" value={manuel.nom} onChange={(e) => setManuel({ ...manuel, nom: e.target.value })} style={{ ...champ, flex: '1 1 160px' }} />
              <input placeholder="Boutique (ville)" value={manuel.lieu} onChange={(e) => setManuel({ ...manuel, lieu: e.target.value })} style={{ ...champ, flex: '1 1 130px' }} />
              <input placeholder="Mobile" value={manuel.tel} onChange={(e) => setManuel({ ...manuel, tel: e.target.value })} style={{ ...champ, flex: '1 1 130px' }} />
              <input placeholder="E-mail" value={manuel.email} onChange={(e) => setManuel({ ...manuel, email: e.target.value })} style={{ ...champ, flex: '1 1 170px' }} />
              <select value={manuel.lang} onChange={(e) => setManuel({ ...manuel, lang: e.target.value })} style={champ} aria-label="Langue du franchisé"><option value="fr">FR</option><option value="nl">NL</option></select>
              <button type="button" disabled={!manuel.nom.trim() || occupe} onClick={() => void ajouter([], manuel)} style={{ ...btn, background: ACCENT, color: '#fff', borderColor: ACCENT, opacity: manuel.nom.trim() ? 1 : 0.55 }}>Ajouter</button>
            </div>
          )}
        </div>

        {aEnvoyer.length > 0 && (
          <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', alignItems: 'center' }}>
            <label style={{ display: 'inline-flex', gap: 6, alignItems: 'center', fontSize: 13, opacity: p.aMail ? 1 : 0.55 }} title={p.aMail ? '' : 'Pas d’e-mail sur la fiche'}>
              <input type="checkbox" checked={mailC && p.aMail} disabled={!p.aMail} onChange={(e) => setMailC(e.target.checked)} /> E-mail au candidat</label>
            <label style={{ display: 'inline-flex', gap: 6, alignItems: 'center', fontSize: 13, opacity: p.aMobile && d.smsPret ? 1 : 0.55 }} title={!d.smsPret ? 'SMS non connecté' : p.aMobile ? '' : 'Pas de mobile sur la fiche'}>
              <input type="checkbox" checked={smsC && p.aMobile && d.smsPret} disabled={!p.aMobile || !d.smsPret} onChange={(e) => setSmsC(e.target.checked)} /> SMS au candidat</label>
            <label style={{ display: 'inline-flex', gap: 6, alignItems: 'center', fontSize: 13 }} title="Un SMS (sinon un e-mail) à chaque franchisé : le candidat va l’appeler, puis deux questions sur son lien">
              <input type="checkbox" checked={aFr} onChange={(e) => setAFr(e.target.checked)} /> Prévenir les franchisés (lien des 2 questions)</label>
            <span style={{ flex: 1 }} />
            {msg && <span style={{ fontSize: 12, color: ROUGE }}>{msg}</span>}
            <button type="button" disabled={occupe || !ids.length || !(mailC || smsC || aFr)} onClick={() => void envoyer()}
              style={{ border: 0, background: ACCENT, color: '#fff', borderRadius: 8, padding: '10px 16px', fontSize: 13, cursor: 'pointer', fontFamily: FONT, opacity: occupe || !ids.length ? 0.55 : 1 }}>
              {occupe ? '…' : `Envoyer${ids.length ? ` (${ids.length})` : ''}`}</button>
          </div>
        )}
      </div>
    </Cadre>
  )
}

function Cadre(p: { nom: string; badge?: React.ReactNode; onFermer: () => void; children: React.ReactNode }) {
  return (
    <div className="crm-plein-fond" onClick={p.onFermer} style={{ position: 'fixed', inset: 0, zIndex: 255, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, width: 'min(1100px, 100%)', maxHeight: '100%', overflow: 'auto', color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', borderBottom: `1px solid ${FILET}` }}>
          <span style={{ fontSize: 16 }}>Appels aux franchisés · {p.nom}</span>
          {p.badge}
          <span style={{ flex: 1 }} />
          <button type="button" aria-label="Fermer" onClick={p.onFermer} style={btn}>✕</button>
        </div>
        {p.children}
      </div>
    </div>
  )
}
