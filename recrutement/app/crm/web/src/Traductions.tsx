/**
 * « Traductions » d'un modèle — relire et corriger les versions NL / EN.
 *
 * Le modèle s'écrit UNE fois, en français. Sa version néerlandaise ou
 * anglaise est produite par l'IA au premier envoi (ou ici, d'un clic) et
 * mise en cache côté serveur. Ce bloc sert à la RELIRE : une traduction
 * corrigée ici est marquée « relue » et l'emporte toujours sur l'IA.
 *
 * La traduction suit le texte français tel qu'il est ENREGISTRÉ : corriger
 * le français en demande une nouvelle (une ancienne ne peut pas partir par
 * erreur avec un sens qui n'est plus le bon).
 */
import { useEffect, useState } from 'react'
import { enregistrerTraduction, lireTraductions, traduire, traduireLot, type Lang, type LigneTraduction } from './langue'
import { coutSms } from './EcrireGroupe'

const ACCENT = '#8D1D2C'
const BLEU = '#2E5E8C'

export function TraductionsModele({ textes, langInitiale = 'nl', ouvertInitial = false, intro, contexte, genre }: {
  /** `sms` : ce texte part en SMS — compteur de caractères sous sa traduction. */
  textes: { label: string; fr: string; lignes?: number; sms?: boolean }[]
  langInitiale?: Exclude<Lang, 'fr'>
  ouvertInitial?: boolean
  /** Remplace la phrase d'aide sous le titre (le dossier n'est pas un e-mail). */
  intro?: string
  /** Libellés courts nombreux (questionnaire) : « Traduire les manquants » part
   *  par lots de 40 en UN appel IA chacun, avec le contexte de la page lue par
   *  le candidat (`tr_contexte` côté serveur). */
  contexte?: 'questionnaire'
  /** Textes de SMS : l'IA les garde aussi brefs que le français (160 caractères par SMS). */
  genre?: 'sms'
}) {
  const [ouvert, setOuvert] = useState(ouvertInitial)
  const [lang, setLang] = useState<Exclude<Lang, 'fr'>>(langInitiale)
  const [lignes, setLignes] = useState<LigneTraduction[] | null>(null)
  const [brouillons, setBrouillons] = useState<Record<number, string>>({})
  const [busy, setBusy] = useState<number | 'tout' | null>(null)
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null)
  const cle = textes.map((t) => t.fr).join('\u0001')

  const charger = async () => {
    setLignes(null); setBrouillons({}); setMsg(null)
    setLignes(await lireTraductions(textes.map((t) => t.fr), lang))
  }
  // Le français s'édite juste au-dessus : on attend une pause dans la frappe
  // avant de relire les traductions, pas une requête par touche.
  useEffect(() => {
    if (!ouvert) return
    const t = window.setTimeout(() => { void charger() }, 500)
    return () => window.clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ouvert, lang, cle])

  const generer = async (i: number | 'tout') => {
    setBusy(i); setMsg(null)
    const cibles = i === 'tout' ? textes.map((_, k) => k).filter((k) => textes[k].fr.trim() && lignes?.[k]?.origine === 'aucune') : [i]
    const r = contexte
      ? await traduireLot(cibles.map((k) => textes[k].fr), lang, undefined, contexte)
      : await traduire(cibles.map((k) => textes[k].fr), lang, genre)
    setBusy(null)
    if (!r.ok) setMsg({ ok: false, t: "Traduction impossible : l'IA n'est pas configurée (Paramètres → IA) ou ne répond pas. Vous pouvez écrire la traduction vous-même." })
    await charger()
  }
  const relue = async (i: number) => {
    const txt = (brouillons[i] ?? lignes?.[i]?.txt ?? '').trim()
    if (!txt) return
    setBusy(i); setMsg(null)
    const ok = await enregistrerTraduction(textes[i].fr, lang, txt)
    setBusy(null)
    setMsg(ok ? { ok: true, t: `« ${textes[i].label} » enregistré comme relu.` } : { ok: false, t: "Refusé : la traduction doit garder exactement les mêmes {variables} et les mêmes liens que le français." })
    if (ok) await charger()
  }
  const oublier = async (i: number) => {
    setBusy(i)
    await enregistrerTraduction(textes[i].fr, lang, '')
    setBusy(null)
    await charger()
  }

  const manquants = lignes ? lignes.filter((l, k) => textes[k].fr.trim() && l.origine === 'aucune').length : 0
  const pastille = (o: LigneTraduction['origine']) => {
    const m = { manuel: ['✓ relue', '#E7F2EA', '#1A6629'], ia: ['automatique', '#EEF3FA', BLEU], aucune: ['pas encore traduite', '#FBF6EC', '#8A6215'] }[o]
    return <span style={{ flex: '0 0 auto', width: 132, textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: m[1], color: m[2], borderRadius: 999, padding: '3px 8px' }}>{m[0]}</span>
  }

  return (
    <div style={{ marginTop: 14, border: '1px solid rgba(46,94,140,.22)', borderRadius: 12, background: '#FAFCFE' }}>
      <button type="button" onClick={() => setOuvert((v) => !v)} aria-expanded={ouvert}
        style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', padding: '11px 14px', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
        <span style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: BLEU, fontWeight: 700 }}>🌐 Traductions</span>
        <span style={{ flex: 1, fontSize: '11.5px', color: '#8A847C' }}>{intro ?? 'Néerlandais et anglais — pour les candidats qui lisent ces langues.'}</span>
        <span style={{ color: '#B8B2A8', transform: ouvert ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>
      </button>
      {ouvert && (
        <div style={{ padding: '0 14px 14px' }}>
          <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.55, marginBottom: 10 }}>
            Rédigez en français : la version {lang === 'nl' ? 'néerlandaise' : 'anglaise'} est produite automatiquement au premier envoi. Relisez-la ici et corrigez-la si besoin — une traduction <b>relue</b> l'emporte toujours. Elle suit le français <b>enregistré</b> : modifier le français demande une nouvelle traduction. Gardez les {'{variables}'} et les liens tels quels.
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10, flexWrap: 'wrap' }}>
            <div role="tablist" style={{ display: 'inline-flex', background: '#F1ECE4', borderRadius: 999, padding: 3 }}>
              {(['nl', 'en'] as const).map((l) => (
                <button key={l} type="button" role="tab" aria-selected={lang === l} onClick={() => setLang(l)}
                  style={{ border: 'none', borderRadius: 999, padding: '5px 14px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', background: lang === l ? '#fff' : 'transparent', color: lang === l ? '#232220' : '#8A847C' }}>
                  {l === 'nl' ? 'NL · Néerlandais' : 'EN · Anglais'}
                </button>
              ))}
            </div>
            {manquants > 0 && (
              <button type="button" onClick={() => void generer('tout')} disabled={busy !== null}
                style={{ marginLeft: 'auto', border: 'none', background: BLEU, color: '#fff', borderRadius: 999, padding: '6px 14px', fontSize: '12px', fontWeight: 700, cursor: busy !== null ? 'default' : 'pointer', fontFamily: 'inherit' }}>
                ✨ {busy === 'tout' ? 'Traduction…' : `Traduire les ${manquants} texte${manquants > 1 ? 's' : ''} manquant${manquants > 1 ? 's' : ''}`}
              </button>
            )}
          </div>
          {msg && <div style={{ fontSize: '12px', color: msg.ok ? '#1A6629' : ACCENT, marginBottom: 8 }}>{msg.t}</div>}
          {!lignes ? <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Chargement…</div> : textes.map((t, i) => {
            if (!t.fr.trim()) return null
            const l = lignes[i]
            const val = brouillons[i] ?? l?.txt ?? ''
            const modifie = brouillons[i] !== undefined && brouillons[i] !== (l?.txt ?? '')
            return (
              <div key={i} style={{ borderTop: '1px solid rgba(35,34,32,.08)', padding: '10px 0' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
                  <span style={{ flex: 1, minWidth: 0, fontSize: '12px', fontWeight: 700, color: '#232220' }}>{t.label}</span>
                  {pastille(l?.origine ?? 'aucune')}
                </div>
                <div style={{ fontSize: '11.5px', color: '#8A847C', whiteSpace: 'pre-wrap', maxHeight: 70, overflow: 'hidden', marginBottom: 6, borderLeft: '2px solid #EFEAE2', paddingLeft: 8 }}>{t.fr}</div>
                <textarea className="crm-in" rows={t.lignes ?? 2} value={val} placeholder={l?.origine === 'aucune' ? 'Pas encore traduit — « ✨ Traduire », ou écrivez la traduction vous-même.' : ''}
                  onChange={(e) => setBrouillons((b) => ({ ...b, [i]: e.target.value }))}
                  style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '8px 10px', fontSize: '13px', lineHeight: 1.5, fontFamily: 'inherit', resize: 'vertical', background: '#fff' }} />
                {/* SMS : ce que coûte la traduction, comme sous le français. */}
                {t.sms && val.trim() && (() => {
                  const k = coutSms(val), kFr = coutSms(t.fr)
                  return (
                    <div style={{ fontSize: '11px', color: k.parts > kFr.parts ? '#8A6215' : '#B8B2A8', marginTop: 4 }}>
                      {val.length} caractères · {k.parts} SMS{k.unicode ? ' (caractère accentué : 70 par SMS)' : ''}
                      {k.parts > kFr.parts ? ` — le français tient en ${kFr.parts}` : ''}
                    </div>
                  )
                })()}
                <div style={{ display: 'flex', gap: 6, marginTop: 6, flexWrap: 'wrap' }}>
                  {l?.origine === 'aucune' && !modifie && (
                    <button type="button" onClick={() => void generer(i)} disabled={busy !== null} style={btn(BLEU, true)}>✨ {busy === i ? 'Traduction…' : 'Traduire'}</button>
                  )}
                  {(modifie || l?.origine === 'ia') && val.trim() && (
                    <button type="button" onClick={() => void relue(i)} disabled={busy !== null} style={btn('#1A6629', true)}>{modifie ? 'Enregistrer la correction' : '✓ Marquer comme relue'}</button>
                  )}
                  {l && l.origine !== 'aucune' && (
                    <button type="button" onClick={() => void oublier(i)} disabled={busy !== null} title="Effacer cette traduction : la suivante sera regénérée automatiquement." style={btn('#8A847C', false)}>Effacer</button>
                  )}
                </div>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}

const btn = (c: string, plein: boolean): React.CSSProperties => ({
  border: plein ? 'none' : '1px solid rgba(35,34,32,.16)', background: plein ? c : '#fff', color: plein ? '#fff' : c,
  borderRadius: 999, padding: '5px 12px', fontSize: '11.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit',
})
