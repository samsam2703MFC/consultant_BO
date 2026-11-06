import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { carteZone, etudierZone, lireEstimation, pdfZone, type Estimation } from './moteurScouting'
import { keur } from './reseau'

/* Fiche d'un emplacement → « Étude de potentiel » (client, 1er nov. 2026 ; maquette validée « fais
 * le tout ») : le Scouting étudie la zone de chalandise (les codes postaux validés), la carte et les
 * chiffres s'affichent, « ↙ Remplacer » reprend le CA (HT) dans la fiche et « 📄 Créer la
 * pré-étude » rend le dossier PDF du Scouting et l'enregistre comme Pré-étude de marché (annexe 4
 * du DIP) — l'ancienne reste dans 📁 Fichiers. Au-dessus d'« Éditer l'emplacement » (z-index 260),
 * Échap la ferme seule. */

const ENCRE = '#1C1A17', SEC = '#5C5852', MUT = '#7A736A', FILET = '#E6E0D8', ACCENT = '#8D1D2C', VERT = '#1A6629', ROUGE = '#B42318', AMBRE = '#8A6215'
const bouton: React.CSSProperties = { border: 0, background: '#EDE7DE', color: ENCRE, borderRadius: 8, padding: '8px 12px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const nf = (n: number) => Math.round(n).toLocaleString('fr-BE')

export type Comparaison = { nom: string; ca: number }

export default function EtudePotentiel(p: {
  lieu: string; cps: string[]; centre: [number, number] | null
  caFiche: number | null; comparer: Comparaison[]; aDejaPreEtude: boolean
  onUtiliser: (caHt: number) => void
  /** Le PDF de la pré-étude : la fiche l'enregistre (tout de suite si l'emplacement existe). */
  onPreEtude: (f: File, est: Estimation) => Promise<string | null>
  onFermer: () => void
}) {
  const [est, setEst] = useState<Estimation | null>(null)
  const [erreur, setErreur] = useState('')
  const [msg, setMsg] = useState('Chargement du Scouting…')
  const [img, setImg] = useState('')
  const [lang, setLang] = useState<'fr' | 'nl'>('fr')
  const [pdf, setPdf] = useState<'' | 'calc' | 'ok'>('')
  const [pdfMsg, setPdfMsg] = useState('')
  // le PDF produit reste ouvrable / téléchargeable ici, même si l'enregistrement sur la fiche échoue
  const [pdfFichier, setPdfFichier] = useState<{ url: string; nom: string } | null>(null)
  useEffect(() => () => { if (pdfFichier) URL.revokeObjectURL(pdfFichier.url) }, [pdfFichier])
  const vivant = useRef(true)
  const scRef = useRef<Awaited<ReturnType<typeof etudierZone>>['sc'] | null>(null)

  useEffect(() => {
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape' && pdf !== 'calc') { e.stopPropagation(); p.onFermer() } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [p, pdf])

  useEffect(() => {
    vivant.current = true
    let fin: number | undefined
    void etudierZone(p.cps, p.centre, (t) => vivant.current && setMsg(t)).then(({ sc, est: e }) => {
      if (!vivant.current) return
      scRef.current = sc
      setEst(e)
      void carteZone(sc).then((u) => vivant.current && setImg(u))
      // le Scouting affine (distances par la route, temps de trajet) : on relit quelques secondes
      let n = 0
      fin = window.setInterval(() => {
        const e2 = lireEstimation(sc, p.cps.length)
        if (e2 && vivant.current) setEst(e2)
        if (++n > 25) window.clearInterval(fin)
      }, 1000)
    }).catch((e: Error) => vivant.current && setErreur(e.message))
    return () => { vivant.current = false; if (fin) window.clearInterval(fin) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  const creerPdf = async () => {
    const sc = scRef.current
    if (!sc || !est) return
    if (p.aDejaPreEtude && !window.confirm('Remplacer la pré-étude actuelle (annexe 4 du DIP) ?\n\nL’ancienne reste dans 📁 Fichiers → Études de marché.')) return
    setPdf('calc'); setPdfMsg('Préparation du dossier…')
    try {
      const r = await pdfZone(sc, lang, (t) => vivant.current && setPdfMsg(t))
      const nom = `pre-etude-scouting-${p.lieu.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'zone'}-${new Date().toISOString().slice(0, 10)}${lang === 'nl' ? '-nl' : ''}.pdf`
      if (!vivant.current) return
      setPdfFichier({ url: URL.createObjectURL(r.blob), nom })
      const err = await p.onPreEtude(new File([r.blob], nom, { type: 'application/pdf' }), est)
      if (!vivant.current) return
      if (err) { setPdf(''); setPdfMsg(err); return }
      setPdf('ok'); setPdfMsg(r.note ? `Pré-étude enregistrée · ${r.note}` : 'Pré-étude enregistrée (annexe 4 du DIP).')
    } catch (e) {
      if (!vivant.current) return
      setPdf(''); setPdfMsg((e as Error).message === 'sans_moteur' ? 'Aucun moteur PDF sur le serveur : ouvrez l’Étude de faisabilité et imprimez le dossier.' : `PDF impossible : ${(e as Error).message}`)
    }
  }

  const titreZone = p.cps.length ? `${p.cps.length} code${p.cps.length > 1 ? 's' : ''} postal${p.cps.length > 1 ? 'aux' : ''}` : 'rayon du Scouting (zone à tracer)'
  const caHt = est ? est.caHt : 0
  return createPortal(
    <div className="crm-plein-fond" onClick={() => pdf !== 'calc' && p.onFermer()} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.35)', zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: "'Gotham UI', -apple-system, sans-serif" }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, width: 'min(1180px, 100%)', maxHeight: '100%', display: 'flex', flexDirection: 'column', overflow: 'hidden', boxShadow: '0 20px 60px rgba(0,0,0,.25)', color: ENCRE }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '12px 16px', borderBottom: `1px solid ${FILET}`, flexWrap: 'wrap' }}>
          <b style={{ fontSize: 15, fontWeight: 600 }}>Étude de potentiel — {p.lieu}</b>
          <span style={{ fontSize: 11, fontWeight: 600, background: '#EDE7DE', borderRadius: 999, padding: '2px 7px', color: p.cps.length ? SEC : AMBRE }} title={p.cps.join(', ')}>{titreZone}</span>
          <span style={{ flex: 1 }} />
          <span style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 2 }} title="Langue du PDF de la pré-étude">
            {(['fr', 'nl'] as const).map((l) => <button key={l} type="button" onClick={() => setLang(l)} disabled={pdf === 'calc'} style={{ border: 'none', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 600, cursor: 'pointer', background: lang === l ? '#fff' : 'transparent', color: ENCRE, fontFamily: 'inherit' }}>{l.toUpperCase()}</button>)}
          </span>
          <button type="button" onClick={p.onFermer} disabled={pdf === 'calc'} aria-label="Fermer" style={{ ...bouton, width: 32, padding: '7px 0' }}>✕</button>
        </div>
        <div className="crm-pot-corps" style={{ display: 'flex', minHeight: 0, flex: 1, overflow: 'auto' }}>
          <div style={{ flex: '1 1 auto', minWidth: 0, background: '#EAE4DC', display: 'flex', alignItems: 'center', justifyContent: 'center', minHeight: 360 }}>
            {img ? <img src={img} alt="Carte de la zone étudiée" style={{ width: '100%', height: 'auto', display: 'block' }} />
              : <div style={{ color: erreur ? ROUGE : SEC, fontSize: 13, padding: 30, textAlign: 'center' }}>{erreur ? `⚠ ${erreur}` : msg}</div>}
          </div>
          <div style={{ width: 400, flex: '0 0 auto', padding: 16, borderLeft: `1px solid ${FILET}`, display: 'flex', flexDirection: 'column', gap: 12, boxSizing: 'border-box' }}>
            {!est ? <div style={{ color: erreur ? ROUGE : MUT, fontSize: 13 }}>{erreur ? `L’étude n’a pas pu se faire : ${erreur}` : msg}</div> : <>
              <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                <div style={{ fontSize: 30, fontWeight: 600 }} title={`Modèle du Scouting : ${nf(est.caTtc)} € TTC ; HT = TTC ÷ 1,06 (TVA boulangerie)`}>{keur(caHt)}</div>
                <div>
                  <div style={{ fontSize: 12, color: SEC }}>CA estimé HT / an · {keur(est.caTtc)} TTC</div>
                  <span style={{ display: 'inline-block', fontSize: 11, fontWeight: 600, borderRadius: 999, padding: '2px 7px', marginTop: 3, background: est.bloque ? '#FBE4E2' : est.score >= 55 ? '#E3F1E6' : '#FBEBD9', color: est.bloque ? ROUGE : est.score >= 55 ? VERT : AMBRE }}>
                    score {est.score} / 100 · {est.bloque ? 'concurrent fort au centre' : est.score >= 55 ? 'favorable' : 'à creuser'}
                  </span>
                </div>
              </div>
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                {([[nf(est.hh), 'ménages dans la zone'], [keur(est.marche).replace('k€', 'k€'), 'marché boulangerie'], [`${est.n}${est.forts ? ` · ${est.forts} fortes` : ''}`, 'boulangeries'], [`${(est.emprise * 100).toLocaleString('fr-BE', { maximumFractionDigits: 1 })} %`, 'emprise']] as [string, string][]).map(([v, l]) => (
                  <div key={l} style={{ border: `1px solid ${FILET}`, borderRadius: 10, padding: '9px 12px' }}><div style={{ fontSize: 18, fontWeight: 600 }}>{v}</div><div style={{ fontSize: 11, color: MUT }}>{l}</div></div>
                ))}
              </div>
              {p.comparer.length > 0 && <div style={{ fontSize: 12, color: SEC }} title="CA réel du Cockpit, dernière année civile close">Comparé à : {p.comparer.map((c) => `${c.nom} ${keur(c.ca)}`).join(' · ')}</div>}
              <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <span style={{ fontSize: 12, color: SEC, flex: 1 }}>CA potentiel de la fiche : <b style={{ color: ENCRE }}>{p.caFiche ? keur(p.caFiche) : '—'}</b></span>
                <button type="button" style={bouton} onClick={() => p.onUtiliser(Math.round(caHt / 1000) * 1000)}>↙ Remplacer par {keur(caHt)}</button>
              </div>
              <span style={{ flex: 1 }} />
              <button type="button" onClick={() => void creerPdf()} disabled={pdf === 'calc' || pdf === 'ok'} style={{ ...bouton, background: pdf === 'ok' ? '#E3F1E6' : ACCENT, color: pdf === 'ok' ? VERT : '#fff', padding: 11, opacity: pdf === 'calc' ? 0.75 : 1 }}>
                {pdf === 'calc' ? `… ${pdfMsg}` : pdf === 'ok' ? '✓ Pré-étude enregistrée' : `📄 Créer la pré-étude PDF${lang === 'nl' ? ' (NL)' : ''} et l’enregistrer`}
              </button>
              {pdf !== 'calc' && pdfMsg && <div style={{ fontSize: 12, color: pdf === 'ok' ? VERT : ROUGE, textAlign: 'center' }}>{pdfMsg}</div>}
              {pdf !== 'calc' && pdfFichier && <div style={{ display: 'flex', gap: 8, justifyContent: 'center' }}>
                <a href={pdfFichier.url} target="_blank" rel="noopener noreferrer" style={{ ...bouton, textDecoration: 'none' }}>👁 Ouvrir le PDF</a>
                <a href={pdfFichier.url} download={pdfFichier.nom} style={{ ...bouton, textDecoration: 'none' }}>⬇ Télécharger</a>
              </div>}
              {!pdf && !pdfMsg && p.aDejaPreEtude && <div style={{ fontSize: 11.5, color: MUT, textAlign: 'center' }}>Remplace la pré-étude actuelle · l’ancienne reste dans 📁 Fichiers</div>}
            </>}
          </div>
        </div>
      </div>
    </div>,
    document.body,
  )
}
