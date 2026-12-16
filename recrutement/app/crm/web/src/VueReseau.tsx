import { useEffect, useMemo, useRef, useState } from 'react'
import { lireReseau, ecrireAnnexeReseau, listZones, type Reseau, type ZoneLieu } from './api'
import { chargerContours, type Contour } from './contoursCp'
import { useTableCp } from './cpBelgique'
import { chargerPopulationCp, habitants } from './populationCp'
import VueBaux from './VueBaux'
import { STATUTS, TOUS_STATUTS, lieuxDe, nbStatut, type Statut, carteReseauSvg, pointsReseau, zonesReseau, keur, periodeAn, cpDeVille, annexeReseauHtml, dateAnnexe } from './reseau'

/* Développement → Réseau (client, 1er nov. 2026 ; maquette A) : la carte des codes postaux des
 * magasins ouverts, en travaux, signés, en prospection (le Type de la fiche), puis le tableau par section. Tout est lu
 * (Cockpit, emplacements, countdowns, dossiers d'implantation) — rien ne se saisit ici. Le même
 * contenu devient l'annexe 6 du DIP (maquette C) : « 🖨 Annexe 6 du DIP » en montre l'aperçu. */

const ENCRE = '#1C1A17', SEC = '#5C5852', MUT = '#7A736A', FILET = '#E6E0D8', ACCENT = '#8D1D2C', AMBRE = '#8A6215'
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: ENCRE, borderRadius: 8, padding: '7px 12px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const carte: React.CSSProperties = { border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden', background: '#fff' }
const th: React.CSSProperties = { fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, fontWeight: 400, padding: '8px 10px', textAlign: 'left', flex: '0 0 auto' }
const COL = { exp: 200, cp: 170, pot: 104, a: 104, an: 116, dep: 108, val: 96, hab: 104, cli: 104, pen: 92 }
const CLE_ZONES = 'atelierby.crm.reseauZones'
const lire = (k: string) => { try { return localStorage.getItem(k) } catch { return null } }
const ecrire = (k: string, v: string) => { try { localStorage.setItem(k, v) } catch { /* poste sans stockage */ } }

export default function VueReseau(p: { onglet: 'tableau' | 'baux'; onOnglet: (o: 'tableau' | 'baux') => void; onEmplacement: (oppId: number) => void; onNouvelEmplacement: (v: { city: string; postalCode: string; storeId: string }) => void; onCountdown: (id: number, candidat?: string) => void; /** Basculé : le countdown vit au Suivi franchisé du cockpit (son n°, celui du cockpit). */ basculeSuivi?: boolean; onFlash: (ok: boolean, t: string) => void }) {
  const [d, setD] = useState<Reseau | null | 'erreur'>(null)
  const [contours, setContours] = useState<Contour[] | null>(null)
  const [zones, setZones] = useState<ZoneLieu[] | null>(null)
  const [voir, setVoir] = useState<Record<Statut, boolean>>(TOUS_STATUTS)
  const [avecZones, setAvecZones] = useState(lire(CLE_ZONES) !== '0')
  const [occupe, setOccupe] = useState(false)
  const [apercu, setApercu] = useState(false)
  const [pop, setPop] = useState<Map<string, number> | null>(null)
  const table = useTableCp()

  const charger = async (frais = false) => {
    setOccupe(true)
    const r = await lireReseau(frais)
    setOccupe(false)
    setD(r ?? 'erreur')
    if (frais && r) p.onFlash(!r.erreur, r.erreur ? `Cockpit : ${r.erreur}` : 'Chiffres du Cockpit relus.')
  }
  useEffect(() => { void charger(); void chargerContours().then(setContours).catch(() => setContours([])); void listZones().then(setZones); void chargerPopulationCp().then(setPop).catch(() => setPop(new Map())) }, [])

  const res = d && d !== 'erreur' ? d : null
  const svg = useMemo(() => (res && contours?.length
    ? carteReseauSvg({ points: pointsReseau(res, table, voir), zones: avecZones ? zonesReseau(res, zones, voir) : new Map(), contours, W: 1180, H: 470 })
    : ''), [res, contours, zones, table, voir, avecZones])

  if (d === null) return <div style={{ padding: 30, color: MUT }}>Lecture du réseau…</div>
  if (d === 'erreur') return <div style={{ padding: 30, color: ACCENT }}>Le réseau n’a pas pu être lu. <button type="button" style={bouton} onClick={() => void charger()}>Réessayer</button></div>
  const r = d
  const [a3, a2, a1] = r.annees
  const periode = periodeAn(r.moisClos)
  const nb = (s: Statut) => nbStatut(r, s)
  const lieux = [...r.travaux, ...r.signes, ...r.prospection]
  const sansCp = [...r.ouverts.map((o) => ({ n: o.nom, cp: o.cp || cpDeVille(o.ville, table) })), ...lieux.map((o) => ({ n: o.nom, cp: o.cp || cpDeVille(o.ville, table) }))].filter((x) => !x.cp).map((x) => x.n)

  const penCsv = (oppId: number | null, cp: string, ville: string, clients: number | null) => {
    const h = zoneDe(oppId, cp, ville).hab
    return clients && h ? ((clients / h) * 100).toFixed(2).replace('.', ',') : ''
  }
  const exporter = () => {
    const q = (v: unknown) => { const s = String(v ?? ''); return /[;"\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s }
    const lignes = [['Section', 'Magasin', 'Exploitant', 'E-mail de contact', 'Code postal', 'CA potentiel', `CA ${a3}`, `CA ${a2}`, `CA ${a1}`, `CA ${r.annee} (${periode})`, `${r.annee - 1} mêmes mois`, 'Franchisé depuis', 'Habitants (zone)', 'Codes postaux', 'Clients uniques / mois', 'Pénétration (%)'].join(';')]
    for (const o of r.ouverts) lignes.push(['Ouvert', o.nom, o.proprietaire || o.exploitant, o.contactEmail ?? '', o.cp || cpDeVille(o.ville, table), o.potentiel ?? '', o.ans[a3] ?? '', o.ans[a2] ?? '', o.ans[a1] ?? '', o.ytd ?? '', o.ytdRef ?? '', o.depuis ?? '', zoneDe(o.oppId, o.cp, o.ville).hab ?? '', zoneDe(o.oppId, o.cp, o.ville).cps.join(' '), o.clients ?? '', penCsv(o.oppId, o.cp, o.ville, o.clients ?? null)].map(q).join(';'))
    for (const st of ['travaux', 'signe', 'prospection'] as const) for (const o of lieuxDe(r, st)) lignes.push([STATUTS[st].fr, o.nom, o.proprietaire || (st === 'prospection' ? '' : o.candidat), o.contactEmail ?? '', o.cp || cpDeVille(o.ville, table), o.potentiel ?? '', '', '', '', '', '', '', zoneDe(o.oppId, o.cp, o.ville).hab ?? '', zoneDe(o.oppId, o.cp, o.ville).cps.join(' '), o.clients ?? '', penCsv(o.oppId, o.cp, o.ville, o.clients ?? null)].map(q).join(';'))
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob(['﻿' + lignes.join('\n')], { type: 'text/csv;charset=utf-8' }))
    a.download = `reseau-${r.lu.slice(0, 10)}.csv`; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 2000)
  }

  // CA en k€, sans pourcentage (client, 1er nov. 2026 : « retirer les % ») — l'évolution reste dans l'annexe 6.
  const ca = (v: number | null, w: number, sous?: string) => (
    <span style={{ width: w, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', fontVariantNumeric: 'tabular-nums' }}>
      {keur(v)}
      {sous && v != null && v > 0 && <div style={{ fontSize: 10.5, color: MUT }}>{sous}</div>}
    </span>
  )
  const cp = (code: string, ville: string, s: Statut) => {
    const c = code || cpDeVille(ville, table)
    return (
      <span style={{ width: COL.cp, flex: '0 0 auto', padding: '0 10px', display: 'flex', alignItems: 'center', gap: 6, minWidth: 0 }}>
        <span style={{ background: STATUTS[s].bg, color: STATUTS[s].c, borderRadius: 6, padding: '2px 7px', fontSize: 11, fontWeight: 400, width: 46, textAlign: 'center', flex: '0 0 auto' }}>{c || '—'}</span>
        <span style={{ color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{ville}</span>
      </span>
    )
  }
  // « ✓ validé » / « à valider » : le code postal et le CA potentiel se valident dans la fiche de l'emplacement.
  const etatVal = (v: { valide: unknown | null }) => (
    <span style={{ width: COL.val, flex: '0 0 auto', padding: '0 10px', textAlign: 'right' }}>
      {v.valide
        ? <span style={{ fontSize: 11, fontWeight: 400, color: '#1A6629', background: '#E3F1E6', borderRadius: 6, padding: '2px 7px', display: 'inline-block', width: 70, textAlign: 'center' }}>✓ validé</span>
        : <span style={{ fontSize: 11, fontWeight: 400, color: AMBRE, background: '#FBEBD9', borderRadius: 6, padding: '2px 7px', display: 'inline-block', width: 70, textAlign: 'center' }}>à valider</span>}
    </span>
  )
  const expl = (nom?: string, mail?: string) => (
    <span style={{ width: COL.exp, flex: '0 0 auto', padding: '0 10px', minWidth: 0, overflow: 'hidden' }}>
      <div style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: nom ? '#1C1A17' : MUT }} title={nom || 'À renseigner sur la fiche de l’emplacement'}>{nom || '—'}</div>
      {mail && <a href={'mailto:' + mail} onClick={(e) => e.stopPropagation()} style={{ display: 'block', fontSize: 11, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={mail}>{mail}</a>}
    </span>
  )
  const ligne = (cle: string, nom: React.ReactNode, cellules: React.ReactNode, onClick?: () => void, titre?: string) => (
    <div key={cle} onClick={onClick} title={titre} className="crm-res-ligne"
      style={{ display: 'flex', alignItems: 'center', padding: '9px 0', borderTop: '1px solid #EDE7DE', fontSize: 13, cursor: onClick ? 'pointer' : 'default' }}>
      <span className="crm-res-mag" style={{ flex: '1 1 auto', minWidth: 180, padding: '0 10px' }}>{nom}</span>{cellules}
    </div>
  )
  // Habitants de la zone de chalandise (sinon du code postal du lieu) ; clients uniques par mois :
  // pas encore chiffrés (client) — la pénétration = clients ÷ habitants, dès qu'ils le seront.
  const cpsDe = (oppId: number | null, cp: string, ville: string): { cps: string[]; zone: boolean } => {
    const z = oppId ? zones?.find((x) => x.oppId === oppId) : undefined
    if (z?.cps.length) return { cps: z.cps.map((c) => c.cp), zone: true }
    const c = cp || cpDeVille(ville, table)
    return { cps: c ? [c] : [], zone: false }
  }
  const zoneDe = (oppId: number | null, cp: string, ville: string) => {
    const z = cpsDe(oppId, cp, ville)
    return { ...z, hab: habitants(pop, z.cps) }
  }
  const penet = (oppId: number | null, cp: string, ville: string, clients: number | null) => {
    const z = zoneDe(oppId, cp, ville)
    const nf = (n: number) => n.toLocaleString('fr-BE')
    const titre = z.zone ? `Zone de chalandise : ${z.cps.length} code${z.cps.length > 1 ? 's' : ''} postal${z.cps.length > 1 ? 'aux' : ''} (${z.cps.join(', ')})` : z.cps.length ? `Code postal ${z.cps[0]} seul : zone de chalandise à tracer` : 'Code postal inconnu'
    return (<>
      <span style={{ width: COL.hab, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', fontVariantNumeric: 'tabular-nums' }} title={`${titre} · recensement 2021, estimation (maille de 1 km²)`}>
        {pop === null ? <span style={{ color: MUT }}>…</span> : z.hab ? nf(z.hab) : <span style={{ color: MUT }}>—</span>}
        <div style={{ fontSize: 10.5, color: z.zone ? MUT : AMBRE }}>{z.zone ? `${z.cps.length} CP` : z.cps.length ? 'CP seul' : ''}</div>
      </span>
      <span style={{ width: COL.cli, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', color: clients ? ENCRE : MUT }} title="Clients uniques par mois : estimation saisie sur la fiche de l’emplacement (un clic sur la ligne)">{clients ? nf(clients) : 'à chiffrer'}</span>
      <span style={{ width: COL.pen, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', color: clients && z.hab ? ENCRE : MUT, fontWeight: clients && z.hab ? 400 : 400 }} title="Clients uniques par mois ÷ habitants de la zone">{clients && z.hab ? `${((clients / z.hab) * 100).toLocaleString('fr-BE', { maximumFractionDigits: 1 })} %` : '—'}</span>
    </>)
  }
  const aValider = [...r.ouverts, ...lieux].filter((x) => !x.valide).length
  const vide = <span style={{ width: COL.a, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', color: MUT }}>—</span>
  const section = (s: Statut, contenu: React.ReactNode, n: number) => voir[s] && (
    <div key={s}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 10px', background: '#FBF9F5', borderTop: `1px solid ${FILET}`, fontSize: 12, fontWeight: 400 }}>
        <span style={{ width: 10, height: 10, borderRadius: 3, background: STATUTS[s].c }} />{STATUTS[s].fr}<span style={{ color: MUT, fontWeight: 400 }}>{n}</span>
      </div>
      {n === 0 ? <div style={{ padding: '10px 10px', color: MUT, fontSize: 12.5, borderTop: '1px solid #EDE7DE' }}>Aucun.</div> : contenu}
    </div>
  )

  return (
    <div style={{ fontSize: 13, color: ENCRE }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 12 }}>
        <h1 style={{ fontSize: 22, fontWeight: 400, margin: 0 }} title="Les sections suivent le Type de la fiche emplacement : Ouvert (ou boutique du Cockpit reliée), En travaux, Signé, Prospection (et Disponible). Le même contenu fait l’annexe 6 du DIP.">Réseau</h1>
        <span style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 2 }}>
          {([['tableau', 'Carte et tableau'], ['baux', 'Échéances des baux']] as const).map(([k, t]) => (
            <button key={k} type="button" aria-pressed={p.onglet === k} onClick={() => p.onOnglet(k)}
              style={{ border: 'none', borderRadius: 7, padding: '5px 11px', fontSize: 12.5, fontWeight: p.onglet === k ? 700 : 400, cursor: 'pointer', fontFamily: 'inherit', background: p.onglet === k ? '#fff' : 'transparent', color: ENCRE }}>{t}</button>
          ))}
        </span>
        <span style={{ flex: 1 }} />
        {p.onglet === 'tableau' && <>
        <button type="button" style={bouton} disabled={occupe} onClick={() => void charger(true)} title={`Relire le Cockpit (lu le ${r.lu.slice(8, 10)}/${r.lu.slice(5, 7)} à ${r.lu.slice(11, 16)})`}>{occupe ? '…' : '↻ Cockpit'}</button>
        <button type="button" style={{ ...bouton, ...(avecZones ? { background: ACCENT, color: '#fff' } : {}) }} aria-pressed={avecZones}
          onClick={() => { setAvecZones(!avecZones); ecrire(CLE_ZONES, avecZones ? '0' : '1') }}>🗺 Zones de chalandise</button>
        <button type="button" style={bouton} onClick={exporter}>⬇ Exporter</button>
        <button type="button" style={{ ...bouton, background: ACCENT, color: '#fff' }} onClick={() => setApercu(true)}>🖨 Annexe 6 du DIP</button>
        </>}
      </div>
      {p.onglet === 'baux' ? <VueBaux reseau={r} onEmplacement={p.onEmplacement} /> : <>
      {r.erreur && <div style={{ fontSize: 12.5, color: AMBRE, background: '#FBEBD9', borderRadius: 8, padding: '8px 12px', marginBottom: 10 }}>⚠ {r.erreur}</div>}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 10 }}>
        {(Object.keys(STATUTS) as Statut[]).map((s) => (
          <button key={s} type="button" aria-pressed={voir[s]} onClick={() => setVoir({ ...voir, [s]: !voir[s] })}
            style={{ ...bouton, padding: '5px 10px', fontSize: 12, display: 'inline-flex', alignItems: 'center', gap: 6, opacity: voir[s] ? 1 : 0.45, borderRadius: 8 }}>
            <i style={{ width: 10, height: 10, borderRadius: 3, background: STATUTS[s].c, display: 'inline-block' }} />{STATUTS[s].fr} <b style={{ fontWeight: 400 }}>{nb(s)}</b>
          </button>
        ))}
        {aValider > 0 && <span style={{ fontSize: 12, fontWeight: 400, color: AMBRE, background: '#FBEBD9', borderRadius: 8, padding: '5px 10px' }} title="Code postal et CA potentiel à valider dans la fiche de chaque emplacement (un clic sur la ligne)">{aValider} à valider</span>}
      </div>
      <div style={{ ...carte, padding: 6 }}>
        {svg ? <div className="crm-res-carte" dangerouslySetInnerHTML={{ __html: svg }} /> : <div style={{ padding: 40, color: MUT, textAlign: 'center' }}>{contours === null ? 'Chargement de la carte…' : 'Carte indisponible.'}</div>}
      </div>
      {sansCp.length > 0 && <div style={{ fontSize: 12, color: AMBRE, marginTop: 6 }}>⚠ Pas sur la carte (code postal inconnu) : {sansCp.join(', ')} — renseignez le code postal de l’emplacement.</div>}

      <div style={{ ...carte, marginTop: 16, overflowX: 'auto' }}>
        <div style={{ minWidth: 1600 }}>
          <div style={{ display: 'flex', alignItems: 'center', borderBottom: `1px solid ${FILET}` }}>
            <span className="crm-res-mag" style={{ ...th, flex: '1 1 auto', minWidth: 180 }}>Magasin</span>
            <span style={{ ...th, width: COL.exp }} title="Propriétaire / exploitant et e-mail de contact, saisis sur la fiche de l’emplacement (bloc Réseau)">Exploitant</span>
            <span style={{ ...th, width: COL.cp }}>Code postal</span>
            <span style={{ ...th, width: COL.pot, textAlign: 'right' }} title="CA plan du dossier d’implantation, sinon CA prévu de l’emplacement">CA potentiel</span>
            <span style={{ ...th, width: COL.a, textAlign: 'right' }}>CA {a3}</span>
            <span style={{ ...th, width: COL.a, textAlign: 'right' }}>CA {a2}</span>
            <span style={{ ...th, width: COL.a, textAlign: 'right' }}>CA {a1}</span>
            <span style={{ ...th, width: COL.an, textAlign: 'right' }} title={`Mois clos de ${r.annee}`}>{r.annee}</span>
            <span style={{ ...th, width: COL.dep, textAlign: 'right' }}>Franchisé depuis</span>
            <span style={{ ...th, width: COL.hab, textAlign: 'right' }} title="Habitants des codes postaux de la zone de chalandise (sinon du code postal du lieu) — recensement 2021, estimation">Habitants</span>
            <span style={{ ...th, width: COL.cli, textAlign: 'right' }} title="Clients uniques par mois">Clients / mois</span>
            <span style={{ ...th, width: COL.pen, textAlign: 'right' }} title="Clients uniques par mois ÷ habitants de la zone">Pénétration</span>
            <span style={{ ...th, width: COL.val, textAlign: 'right' }} title="Code postal et CA potentiel validés dans la fiche de l’emplacement (un clic sur la ligne l’ouvre)">Validé</span>
          </div>
          {section('ouvert', r.ouverts.map((o) => ligne('o' + (o.id || 'opp' + o.oppId),
            <><span style={{ fontWeight: 400 }}>{o.nom}</span>{o.sansCockpit ? <div style={{ fontSize: 11, color: AMBRE }} title="Type « Ouvert » : reliez sa boutique du Cockpit sur la fiche pour ses chiffres">Boutique du Cockpit à relier</div>
              : (o.exploitant || o.franchise === false) && <div style={{ fontSize: 11, color: MUT }}>{o.franchise === false ? 'En propre' : o.exploitant}</div>}</>,
            <>{expl(o.proprietaire || o.exploitant, o.contactEmail)}{cp(o.cp, o.ville, 'ouvert')}<span style={{ width: COL.pot, flex: '0 0 auto', textAlign: 'right', padding: '0 10px' }}>{keur(o.potentiel)}</span>
              {ca(o.ans[a3] ?? null, COL.a)}{ca(o.ans[a2] ?? null, COL.a)}{ca(o.ans[a1] ?? null, COL.a)}{ca(o.ytd, COL.an, periode)}
              <span style={{ width: COL.dep, flex: '0 0 auto', textAlign: 'right', padding: '0 10px' }} title={o.ouvertLe ? `Ouvert : ${o.ouvertLe}` : ''}>{o.depuis ?? '—'}</span>{penet(o.oppId, o.cp, o.ville, o.clients ?? null)}{etatVal(o)}</>,
            o.oppId ? () => p.onEmplacement(o.oppId as number) : () => p.onNouvelEmplacement({ city: o.ville || o.nom, postalCode: o.cp || cpDeVille(o.ville, table), storeId: o.id }),
            o.oppId ? 'Ouvrir la fiche de l’emplacement : code postal, CA potentiel, validation' : 'Aucun emplacement relié : créer sa fiche (code postal, CA potentiel, validation)')), r.ouverts.length)}
          {(['travaux', 'signe', 'prospection'] as const).map((st) => section(st, lieuxDe(r, st).map((o) => ligne(st[0] + o.oppId,
            <><span style={{ fontWeight: 400 }}>{o.nom}</span><div style={{ fontSize: 11, color: MUT }}>
              {st === 'prospection'
                ? (o.candidats ? `${o.candidats} candidat${o.candidats > 1 ? 's' : ''} · étape ${o.etape}/${r.nbEtapes}` : 'Aucun candidat') + (o.candidat ? ` · retenu : ${o.candidat}` : '')
                : (st === 'signe' ? (o.kind === 'dip' ? 'DIP signé · ' : 'Contrat signé · ') : '') + (o.ouverture ? `Ouverture prévue le ${o.ouverture.slice(8, 10)}/${o.ouverture.slice(5, 7)}/${o.ouverture.slice(0, 4)}` : o.countdownId ? 'Ouverture à dater' : 'Countdown à créer') + (o.candidat ? ` · ${o.candidat}` : '')}
              {o.countdownId && <button type="button" onClick={(e) => { e.stopPropagation(); p.onCountdown(o.countdownId as number, o.candidat || undefined) }} style={{ border: 'none', background: 'none', color: ACCENT, padding: 0, marginLeft: 6, cursor: 'pointer', font: 'inherit' }}>{p.basculeSuivi ? 'Suivi franchisé ↗' : 'Countdown ›'}</button>}</div></>,
            <>{expl(o.proprietaire || (st === 'prospection' ? '' : o.candidat), o.contactEmail)}{cp(o.cp, o.ville, st)}<span style={{ width: COL.pot, flex: '0 0 auto', textAlign: 'right', padding: '0 10px' }}>{keur(o.potentiel)}</span>{vide}{vide}{vide}
              <span style={{ width: COL.an, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', color: MUT }}>—</span><span style={{ width: COL.dep, flex: '0 0 auto', textAlign: 'right', padding: '0 10px', color: MUT }}>—</span>{penet(o.oppId, o.cp, o.ville, o.clients ?? null)}{etatVal(o)}</>,
            () => p.onEmplacement(o.oppId), 'Ouvrir la fiche de l’emplacement : Type, code postal, CA potentiel, validation')), lieuxDe(r, st).length))}
        </div>
      </div>
      </>}
      {apercu && <ApercuAnnexe d={r} contours={contours ?? []} zones={zones} onFermer={() => setApercu(false)} onMaj={(a) => setD({ ...r, annexe: a })} onFlash={p.onFlash} />}
    </div>
  )
}

/** L'annexe 6 telle que le DIP la contiendra (FR | NL), et ce qu'elle montre (en travaux et signés, prospection). */
function ApercuAnnexe(p: { d: Reseau; contours: Contour[]; zones: ZoneLieu[] | null; onFermer: () => void; onMaj: (a: Reseau['annexe']) => void; onFlash: (ok: boolean, t: string) => void }) {
  const [lang, setLang] = useState<'fr' | 'nl'>('fr')
  const table = useTableCp()
  const cadre = useRef<HTMLIFrameElement>(null)
  useEffect(() => {
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); p.onFermer() } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [p])
  const date = dateAnnexe(lang)
  const corps = annexeReseauHtml(p.d, { contours: p.contours, table, zones: p.zones, lang, date })
  const titre = lang === 'nl' ? 'BIJLAGE 6: LIJST VAN DE ONDERNEMINGEN DIE TOT HET NETWERK BEHOREN' : 'ANNEXE 6 : LISTE DES ENTREPRISES APPARTENANT AU RÉSEAU'
  const doc = `<!doctype html><html lang="${lang}"><head><meta charset="utf-8"><style>body{margin:0;background:#fff;font-family:Arial,Helvetica,sans-serif;color:#1C1A17}.p{width:178mm;margin:0 auto;padding:12mm 0;font-size:10.5pt;line-height:1.45}h1{font-size:16pt;margin:0 0 4mm}table{width:100%;border-collapse:collapse}td{border:.3mm solid rgba(35,34,32,.24);padding:1.6mm 2mm;vertical-align:top}@page{size:A4;margin:14mm}@media print{.p{padding:0}}</style></head><body><div class="p"><h1>${titre}</h1>${corps}</div></body></html>`
  const basculer = async (k: 'ouverture' | 'recherche') => {
    const a = await ecrireAnnexeReseau({ [k]: !p.d.annexe[k] })
    if (a) p.onMaj(a); else p.onFlash(false, 'Réglage non enregistré.')
  }
  return (
    <div className="crm-plein-fond" onClick={p.onFermer} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.35)', zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, width: 'min(1100px, 100%)', height: 'min(900px, 100%)', display: 'flex', flexDirection: 'column', overflow: 'hidden', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '12px 16px', borderBottom: `1px solid ${FILET}`, flexWrap: 'wrap' }}>
          <b style={{ fontSize: 15, fontWeight: 400 }}>Annexe 6 du DIP</b>
          <span style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 2 }}>
            {(['fr', 'nl'] as const).map((l) => <button key={l} type="button" onClick={() => setLang(l)} style={{ border: 'none', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', background: lang === l ? '#fff' : 'transparent', color: ENCRE }}>{l.toUpperCase()}</button>)}
          </span>
          <label style={{ fontSize: 12.5, display: 'inline-flex', alignItems: 'center', gap: 5 }} title="Les emplacements de type « En travaux » et « Signé »"><input type="checkbox" checked={p.d.annexe.ouverture} onChange={() => void basculer('ouverture')} /> En travaux et signés</label>
          <label style={{ fontSize: 12.5, display: 'inline-flex', alignItems: 'center', gap: 5 }} title="Les emplacements de type « Prospection » et « Disponible »"><input type="checkbox" checked={p.d.annexe.recherche} onChange={() => void basculer('recherche')} /> Prospection</label>
          <span style={{ flex: 1 }} />
          <button type="button" style={{ ...bouton, background: ACCENT, color: '#fff' }} onClick={() => cadre.current?.contentWindow?.print()}>🖨 Imprimer</button>
          <button type="button" style={{ ...bouton, width: 32, padding: '7px 0' }} onClick={p.onFermer} aria-label="Fermer">✕</button>
        </div>
        <iframe ref={cadre} title="Annexe 6" srcDoc={doc} style={{ flex: 1, border: 'none', background: '#EDE7DE' }} />
      </div>
    </div>
  )
}
