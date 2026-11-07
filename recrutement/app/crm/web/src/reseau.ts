import { bordZone, type Contour } from './contoursCp'
import type { TableCp } from './cpBelgique'
import type { Reseau, ZoneLieu } from './api'

/* Développement → Réseau (client, 1er nov. 2026) : la carte des codes postaux des magasins
 * ouverts, en travaux, signés, en prospection (le Type de la fiche emplacement), et le tableau par section — maquette A à l'écran,
 * maquette C dans l'annexe 6 du DIP (« le CA avec évolution en % »). Une seule source pour les
 * deux : `lireReseau` (serveur, `lib/reseau.php`), la carte `carteReseauSvg`, l'annexe
 * `annexeReseauHtml` (remplace `<section data-reseau="annexe"></section>` à la génération). */

/* Les statuts du Réseau = les Types de la fiche emplacement (client, 1er nov. 2026 : « unifier les
 * statuts du tableau avec la liste de la fiche : ouvert, en travaux, signé, prospection ») — mêmes
 * mots, mêmes couleurs que `KINDS` (Emplacements.tsx). « Disponible » compte comme prospection. */
export type Statut = 'ouvert' | 'travaux' | 'signe' | 'prospection'
// `zone` = la zone de chalandise sur la carte (client, 1er nov. 2026 : « plus marquées au niveau couleur »).
export const STATUTS: Record<Statut, { c: string; bg: string; zone: string; fr: string; nl: string }> = {
  ouvert: { c: '#1A6629', bg: '#E3F1E6', zone: '#9CCFA7', fr: 'Ouvert', nl: 'Open' },
  travaux: { c: '#8D1D2C', bg: '#F6E3E6', zone: '#E3A2AC', fr: 'En travaux', nl: 'In werken' },
  signe: { c: '#A0610A', bg: '#FBF0DC', zone: '#EBC37F', fr: 'Signé', nl: 'Ondertekend' },
  prospection: { c: '#2457A6', bg: '#EAF0FB', zone: '#A7C0EA', fr: 'Prospection', nl: 'Prospectie' },
}
export const TOUS_STATUTS: Record<Statut, boolean> = { ouvert: true, travaux: true, signe: true, prospection: true }
/** Les lignes d'une section (les ouverts ont leurs propres colonnes : chiffres du Cockpit). */
export const lieuxDe = (d: Reseau, s: Exclude<Statut, 'ouvert'>) => (s === 'travaux' ? d.travaux : s === 'signe' ? d.signes : d.prospection)
export const nbStatut = (d: Reseau, s: Statut) => (s === 'ouvert' ? d.ouverts.length : lieuxDe(d, s).length)
/** Ce que l'annexe 6 du DIP montre : ouverts toujours, travaux + signés (« ouverture »), prospection (« recherche »). */
export const voirAnnexe = (d: Reseau): Record<Statut, boolean> => ({ ouvert: true, travaux: d.annexe.ouverture, signe: d.annexe.ouverture, prospection: d.annexe.recherche })
export const MARQUE_RESEAU = /<section data-reseau="annexe"><\/section>/g

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim()

/** Le code postal d'une ville (« Hannut » → 4280) quand la boutique n'en porte pas : la commune, sinon une localité. */
export function cpDeVille(ville: string, table: TableCp | null): string {
  if (!table || !ville.trim()) return ''
  const v = sansAccent(ville.split(/\s+[—–-]\s+|,/)[0])
  let loc = ''
  for (const i of table.values()) {
    if (sansAccent(i.commune) === v) return i.cp
    if (!loc && i.localites.some((l) => sansAccent(l) === v)) loc = i.cp
  }
  return loc
}

/* Les villes du plan d'expansion enregistrées dans le Scouting (zones candidates retenues), en MAUVE sur la carte de
 * l'écran Réseau (client, 7 nov. 2026) — jamais dans l'annexe 6 du DIP. */
export const PLAN = { c: '#7B4FA0', bg: '#F1EAF7', fr: 'Plan d’expansion' }
export type PointReseau = { cp: string; statut: Statut | 'plan'; nom: string }
const couleur = (s: Statut | 'plan') => (s === 'plan' ? PLAN.c : STATUTS[s].c)

/** Les villes du plan d'expansion : le code postal dont le centre est le plus proche du point (12 km au plus) ;
 * un code postal déjà occupé par un magasin ou un emplacement du réseau garde sa couleur. */
export function pointsPlan(d: Reseau, contours: Contour[], pris: PointReseau[]): PointReseau[] {
  const occupe = new Set(pris.map((p) => p.cp)), out: PointReseau[] = []
  for (const z of d.plan ?? []) {
    let best: Contour | null = null, dmin = 12
    for (const c of contours) {
      const dk = Math.hypot((c.lat - z.lat) * 111, (c.lng - z.lng) * 111 * Math.cos((z.lat * Math.PI) / 180))
      if (dk < dmin) { dmin = dk; best = c }
    }
    if (best && !occupe.has(best.cp)) { occupe.add(best.cp); out.push({ cp: best.cp, statut: 'plan', nom: z.commune || z.nom }) }
  }
  return out
}
/** Les points de la carte (un par magasin / emplacement qui a un code postal connu). */
export function pointsReseau(d: Reseau, table: TableCp | null, voir: Record<Statut, boolean> = TOUS_STATUTS): PointReseau[] {
  const out: PointReseau[] = []
  if (voir.ouvert) for (const o of d.ouverts) { const cp = o.cp || cpDeVille(o.ville, table); if (cp) out.push({ cp, statut: 'ouvert', nom: o.nom }) }
  for (const s of ['travaux', 'signe', 'prospection'] as const) if (voir[s]) for (const o of lieuxDe(d, s)) {
    const cp = o.cp || cpDeVille(o.ville, table); if (cp) out.push({ cp, statut: s, nom: o.ville || o.nom })
  }
  return out
}

/** Les zones de chalandise des lieux de la carte : cp → statut (le pâle autour de chaque magasin). */
export function zonesReseau(d: Reseau, zones: ZoneLieu[] | null, voir: Record<Statut, boolean>): Map<string, Statut> {
  const m = new Map<string, Statut>()
  if (!zones) return m
  const st = new Map<number, Statut>()
  if (voir.ouvert) for (const o of d.ouverts) if (o.oppId) st.set(o.oppId, 'ouvert')
  for (const s of ['travaux', 'signe', 'prospection'] as const) if (voir[s]) for (const o of lieuxDe(d, s)) st.set(o.oppId, s)
  for (const z of zones) { const s = st.get(z.oppId); if (s) for (const c of z.cps) m.set(c.cp, s) }
  return m
}

/**
 * La carte (SVG) : chaque code postal de Belgique en gris, la zone de chalandise des lieux en pâle,
 * le code de chaque magasin / emplacement plein à sa couleur, une étiquette par point (placée sans
 * chevauchement, reliée par un trait). Cadrée sur les points (marges), proportions tenues.
 */
export function carteReseauSvg(o: { points: PointReseau[]; zones: Map<string, Statut>; contours: Contour[]; W?: number; H?: number; etiquettes?: boolean; taille?: number; aria?: string }): string {
  const W = o.W ?? 1100, H = o.H ?? 460, taille = o.taille ?? 13
  const parCp = new Map(o.contours.map((c) => [c.cp, c]))
  const pts = o.points.map((p) => ({ ...p, c: parCp.get(p.cp) })).filter((p): p is PointReseau & { c: Contour } => !!p.c)
  let minLat = 50.2, maxLat = 50.95, minLng = 3.6, maxLng = 5.6            // Bruxelles et la Wallonie, sans point
  if (pts.length) {
    minLat = Math.min(...pts.map((p) => p.c.lat)); maxLat = Math.max(...pts.map((p) => p.c.lat))
    minLng = Math.min(...pts.map((p) => p.c.lng)); maxLng = Math.max(...pts.map((p) => p.c.lng))
  }
  const cLat = (minLat + maxLat) / 2, cLng = (minLng + maxLng) / 2
  const kx = Math.cos((cLat * Math.PI) / 180)
  let dLat = Math.max(0.35, (maxLat - minLat) * 1.45), dLng = Math.max(0.6, (maxLng - minLng) * 1.3 + 0.35)
  if (dLat / (dLng * kx) > H / W) dLng = dLat / kx * (W / H); else dLat = dLng * kx * (H / W)
  const s = W / (dLng * kx)
  const x0 = cLng - dLng / 2, y0 = cLat + dLat / 2
  const X = (lng: number) => (lng - x0) * kx * s
  const Y = (lat: number) => (y0 - lat) * s
  const anneaux = (c: Contour): number[][][] => { const g = c.feature.geometry; return g.type === 'Polygon' ? g.coordinates : g.type === 'MultiPolygon' ? g.coordinates.flat() : [] }
  const chemin = (c: Contour) => anneaux(c).map((r) => 'M' + r.map((p) => `${X(p[0]).toFixed(1)},${Y(p[1]).toFixed(1)}`).join('L') + 'Z').join('')
  const dedans = (c: Contour) => c.lat < y0 + 0.1 && c.lat > y0 - dLat - 0.1 && c.lng > x0 - 0.15 && c.lng < x0 + dLng + 0.15
  const plein = new Map(pts.map((p) => [p.cp, p.statut]))
  const fonds = o.contours.filter(dedans).map((c) => {
    const st = plein.get(c.cp), z = o.zones.get(c.cp)
    const fill = st ? couleur(st) : z ? STATUTS[z].zone : '#E8E8ED'
    return `<path d="${chemin(c)}" fill="${fill}" stroke="#fff" stroke-width="${st ? 1 : 0.7}"/>`
  }).join('')
  // le bord extérieur de chaque zone, à la couleur de son statut
  const bords = (Object.keys(STATUTS) as Statut[]).map((s) => {
    const liste = o.contours.filter((c) => o.zones.get(c.cp) === s && dedans(c))
    if (!liste.length) return ''
    const d = bordZone(liste).map(([a, b]) => `M${X(a[1]).toFixed(1)},${Y(a[0]).toFixed(1)}L${X(b[1]).toFixed(1)},${Y(b[0]).toFixed(1)}`).join('')
    return `<path d="${d}" fill="none" stroke="${STATUTS[s].c}" stroke-width="1.6" stroke-linecap="round" opacity=".85"/>`
  }).join('')
  // Étiquettes : la plus haute d'abord, à droite sinon à gauche, décalée verticalement si elle chevauche.
  const pris: [number, number, number, number][] = []
  const chevauche = (r: [number, number, number, number]) => pris.some((q) => !(r[0] + r[2] + 4 < q[0] || q[0] + q[2] + 4 < r[0] || r[1] + r[3] + 3 < q[1] || q[1] + q[3] + 3 < r[1]))
  let etiq = ''
  if (o.etiquettes !== false) {
    for (const p of [...pts].sort((a, b) => Y(a.c.lat) - Y(b.c.lat))) {
      const x = X(p.c.lng), y = Y(p.c.lat), h = taille + 9, w = (p.nom.length + p.cp.length + 1) * taille * 0.56 + 16
      let place: [number, number, number, number] | null = null
      for (const dy of [0, -h - 4, h + 4, -2 * (h + 4), 2 * (h + 4), -3 * (h + 4), 3 * (h + 4)]) {
        for (const cote of [1, -1]) {
          const rx = cote > 0 ? x + 14 : x - 14 - w
          const r: [number, number, number, number] = [rx, y - h / 2 + dy, w, h]
          if (rx >= 2 && rx + w <= W - 2 && r[1] >= 2 && r[1] + h <= H - 2 && !chevauche(r)) { place = r; break }
        }
        if (place) break
      }
      if (!place) place = [Math.min(x + 14, W - w - 2), y - h / 2, w, h]
      pris.push(place)
      const [rx, ry] = place, lx = rx > x ? rx : rx + w, coul = couleur(p.statut)
      etiq += `<line x1="${x.toFixed(1)}" y1="${y.toFixed(1)}" x2="${lx.toFixed(1)}" y2="${(ry + h / 2).toFixed(1)}" stroke="${coul}" stroke-width="1"/>`
        + `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="3.5" fill="${coul}" stroke="#fff" stroke-width="1.5"/>`
        + `<rect x="${rx.toFixed(1)}" y="${ry.toFixed(1)}" rx="5" width="${w.toFixed(1)}" height="${h}" fill="#fff" stroke="${coul}" stroke-width="1"/>`
        + `<text x="${(rx + 8).toFixed(1)}" y="${(ry + h / 2).toFixed(1)}" dominant-baseline="central" font-size="${taille}" style="font-family:Arial,Helvetica,sans-serif"><tspan fill="#1D1D1F" font-weight="600">${esc(p.nom)}</tspan><tspan fill="#86868B"> ${esc(p.cp)}</tspan></text>`
    }
  }
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${W} ${H}" width="100%" style="display:block;background:#FBFBFD" role="img" aria-label="${esc(o.aria ?? 'Carte du réseau')}">`
    + `<clipPath id="cadre-reseau-${W}"><rect width="${W}" height="${H}"/></clipPath><g clip-path="url(#cadre-reseau-${W})">${fonds}${bords}</g>${etiq}</svg>`
}

/** « 1er novembre 2026 » / « 1 november 2026 » : la date de l'état du réseau. */
export function dateAnnexe(lang: 'fr' | 'nl', d = new Date()): string {
  const t = d.toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })
  return lang === 'fr' ? t.replace(/^1 /, '1er ') : t
}

/** « 612 k€ » (FR) / « € 612k » (NL). */
export function keur(v: number | null | undefined, lang: 'fr' | 'nl' = 'fr'): string {
  if (v == null || !(v > 0)) return '—'
  const k = Math.round(v / 1000)
  const n = k.toLocaleString(lang === 'nl' ? 'nl-BE' : 'fr-BE')
  return lang === 'nl' ? `€ ${n}k` : `${n} k€`
}
/** Évolution en % (« +7 % »), '' sans base. */
export function evol(de: number | null | undefined, a: number | null | undefined): number | null {
  return de && de > 0 && a && a > 0 ? (a / de - 1) * 100 : null
}
export const evolTxt = (p: number | null, lang: 'fr' | 'nl' = 'fr') => (p == null ? '' : `${p >= 0 ? '+' : '−'}${Math.abs(Math.round(p))}${lang === 'nl' ? '%' : ' %'}`)

const MOIS = { fr: ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'], nl: ['jan.', 'feb.', 'mrt.', 'apr.', 'mei', 'jun.', 'jul.', 'aug.', 'sep.', 'okt.', 'nov.', 'dec.'] }
/** « janv.–oct. » : les mois clos de l'année en cours. */
export const periodeAn = (moisClos: number, lang: 'fr' | 'nl' = 'fr') => (moisClos <= 0 ? '' : moisClos === 1 ? MOIS[lang][0] : `${MOIS[lang][0]}–${MOIS[lang][moisClos - 1]}`)

/**
 * L'annexe 6 du DIP (maquette C) : la carte, la légende, puis le tableau par section — magasin ·
 * CP · CA potentiel · CA N-3, N-2, N-1 et l'année en cours (mois clos) AVEC l'évolution en % · depuis.
 * Les sections « en travaux · signés » (réglage « ouverture ») et « prospection » (« recherche »)
 * suivent le réglage de l'écran Réseau.
 */
export function annexeReseauHtml(d: Reseau | null, o: { contours: Contour[]; table: TableCp | null; zones: ZoneLieu[] | null; lang: 'fr' | 'nl'; date: string }): string {
  const nl = o.lang === 'nl'
  const L = (fr: string, n: string) => (nl ? n : fr)
  if (!d) return `<p>${L('Les chiffres du réseau n’ont pas pu être lus (Cockpit) : régénérez le document.', 'De cijfers van het netwerk konden niet worden gelezen (Cockpit): genereer het document opnieuw.')}</p>`
  const voir = voirAnnexe(d)
  const pts = pointsReseau(d, o.table, voir)
  const carte = o.contours.length ? carteReseauSvg({ points: pts, zones: zonesReseau(d, o.zones, voir), contours: o.contours, W: 1000, H: 520, taille: 15, aria: L('Carte du réseau', 'Kaart van het netwerk') }) : ''
  const nb = (s: Statut) => nbStatut(d, s)
  const legende = (Object.keys(STATUTS) as Statut[]).filter((s) => voir[s]).map((s) =>
    `<span style="margin-right:5mm;white-space:nowrap"><span style="display:inline-block;width:3mm;height:3mm;border-radius:.6mm;background:${STATUTS[s].c};vertical-align:middle;margin-right:1.5mm"></span>${nl ? STATUTS[s].nl : STATUTS[s].fr} (${nb(s)})</span>`).join('')
  const [a3, a2, a1] = d.annees
  const p = periodeAn(d.moisClos, o.lang)
  const cellCa = (v: number | null, ref: number | null) => {
    const e = evolTxt(evol(ref, v), o.lang)
    return `<td style="text-align:right;white-space:nowrap">${keur(v, o.lang)}${e ? `<br><span style="font-size:8pt;color:${(evol(ref, v) ?? 0) >= 0 ? '#1A6629' : '#B42318'}">${e}</span>` : ''}</td>`
  }
  // L'exploitant (client, 1er nov. 2026 : la liste « entreprises du réseau » rejoint le tableau des magasins)
  const exp = (nom: string, mail: string) => `<td style="word-break:break-word">${nom ? esc(nom) : '—'}${mail ? `<br><span style="font-size:8pt;color:#5A5A5F">${esc(mail)}</span>` : ''}</td>`
  const tete = `<thead><tr><td><strong>${L('Magasin', 'Winkel')}</strong></td><td><strong>${L('Exploitant', 'Uitbater')}</strong></td><td><strong>${L('Code postal', 'Postcode')}</strong></td><td style="text-align:right"><strong>${L('CA potentiel', 'Omzetpotentieel')}</strong></td>`
    + `<td style="text-align:right"><strong>${a3}</strong></td><td style="text-align:right"><strong>${a2}</strong></td><td style="text-align:right"><strong>${a1}</strong></td>`
    + `<td style="text-align:right"><strong>${d.annee}*</strong></td><td style="text-align:right"><strong>${L('Depuis', 'Sinds')}</strong></td></tr></thead>`
  const sec = (s: Statut) => `<tr><td colspan="9" style="background:#F8F8FA;color:${STATUTS[s].c}"><strong>${nl ? STATUTS[s].nl : STATUTS[s].fr} (${nb(s)})</strong></td></tr>`
  const vide = '<td style="text-align:right">—</td>'
  const ville = (v: string, cp: string) => `${esc(cp || cpDeVille(v, o.table) || '—')}${v ? ` <span style="color:#5A5A5F">${esc(v)}</span>` : ''}`
  let lignes = sec('ouvert') + (d.ouverts.length ? d.ouverts.map((m) =>
    `<tr><td>${esc(m.nom)}${m.franchise === false ? `<br><span style="font-size:8pt;color:#86868B">${L('en propre', 'eigen winkel')}</span>` : ''}</td>${exp(m.proprietaire || m.exploitant, m.contactEmail ?? '')}<td>${ville(m.ville, m.cp)}</td><td style="text-align:right">${keur(m.potentiel, o.lang)}</td>`
    + cellCa(m.ans[a3] ?? null, null) + cellCa(m.ans[a2] ?? null, m.ans[a3] ?? null) + cellCa(m.ans[a1] ?? null, m.ans[a2] ?? null) + cellCa(m.ytd, m.ytdRef)
    + `<td style="text-align:right">${m.depuis ?? '—'}</td></tr>`).join('') : `<tr><td colspan="9">—</td></tr>`)
  for (const s of ['travaux', 'signe'] as const) if (voir[s]) lignes += sec(s) + (lieuxDe(d, s).length ? lieuxDe(d, s).map((m) =>
    `<tr><td>${esc(m.nom)}${s === 'signe' ? `<br><span style="font-size:8pt;color:#86868B">${m.kind === 'dip' ? L('DIP signé', 'DIP ondertekend') : L('Contrat signé', 'Contract ondertekend')}</span>` : ''}</td>${exp(m.proprietaire || m.candidat, m.contactEmail ?? '')}<td>${ville(m.ville, m.cp)}</td><td style="text-align:right">${keur(m.potentiel, o.lang)}</td>${vide}${vide}${vide}${vide}<td style="text-align:right">${m.ouverture ? esc(m.ouverture.slice(0, 4)) : '—'}</td></tr>`).join('') : `<tr><td colspan="9">—</td></tr>`)
  if (voir.prospection) lignes += sec('prospection') + (d.prospection.length ? d.prospection.map((m) =>
    `<tr><td>${esc(m.nom)}</td>${exp(m.proprietaire ?? '', m.contactEmail ?? '')}<td>${ville(m.ville, m.cp)}</td><td style="text-align:right">${keur(m.potentiel, o.lang)}</td>${vide}${vide}${vide}${vide}${vide}</tr>`).join('') : `<tr><td colspan="9">—</td></tr>`)
  const note = L(`* ${d.annee} : ${p || 'aucun mois clos'}, comparé aux mêmes mois de ${d.annee - 1}. Chiffres d’affaires hors TVA issus du Cockpit du réseau, par année civile ; l’évolution compare chaque année à la précédente. Le CA potentiel est l’estimation du dossier d’implantation de l’emplacement : ce n’est ni une prévision, ni une garantie de chiffre d’affaires.`,
    `* ${d.annee}: ${p || 'geen afgesloten maand'}, vergeleken met dezelfde maanden van ${d.annee - 1}. Omzet exclusief btw uit de Cockpit van het netwerk, per kalenderjaar; de evolutie vergelijkt elk jaar met het vorige. Het omzetpotentieel is de raming uit het vestigingsdossier van de locatie: het is noch een prognose, noch een omzetgarantie.`)
  return `<p>${L(`État du réseau au ${esc(o.date)}.`, `Toestand van het netwerk op ${esc(o.date)}.`)}</p>`
    + (carte ? `<figure style="margin:0 0 2mm;break-inside:avoid">${carte}<figcaption style="font-size:9pt;color:#5A5A5F;margin-top:1.5mm;text-align:left">${legende}</figcaption></figure>` : '')
    + `<table style="font-size:9pt">${tete}${lignes}</table>`
    + `<p style="font-size:8.5pt;color:#5A5A5F">${note}</p>`
}
