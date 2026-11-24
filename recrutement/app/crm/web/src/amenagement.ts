import type { ImplReseau, ImplRefPoste } from './api'
import { posteBrut } from './implref'

/**
 * Annexe 8 du DIP « Liste des frais d'aménagement et autres dépenses spécifiques liées à l'Enseigne »
 * (client, 5 nov. 2026 : « en fonction du référentiel des emplacements, séparer le matériel de la finition
 * du bâtiment » — proposition C ; « ici j'ai les bons montants » : le Catalogue des postes). La section
 * `<section data-amenagement="annexe8">…repli…</section>` est remplacée à la génération par les postes du
 * catalogue (Implantations → Catalogue des postes), rangés par leur colonne « Annexe 8 » :
 *  · A. Finition et aménagement du bâtiment : chaque ligne des postes « Bâtiment », et le total ramené au m²
 *    de la surface du point de vente (dossier d'implantation, sinon l'emplacement) ;
 *  · B. Matériel et équipements : les postes « Matériel » au forfait, avec leur financement (crédit / leasing) ;
 *  · C. Identité de l'Enseigne : les postes « Enseigne ».
 * Un poste « — » (droits, formation, provision, modules) n'y figure pas. Montant d'un poste = la somme de ses
 * lignes (`posteBrut`, la règle du catalogue). Sans référentiel, le repli (tableau du modèle) reste.
 */
export const MARQUE_AMENAGEMENT = /<section data-amenagement="annexe8">([\s\S]*?)<\/section>/g
export type NatureAnnexe8 = '' | 'batiment' | 'materiel' | 'enseigne'
export const NATURES_ANNEXE8: [NatureAnnexe8, string][] = [['batiment', 'Bâtiment'], ['materiel', 'Matériel'], ['enseigne', 'Enseigne'], ['', '—']]

type Lang = 'fr' | 'nl'
const T = {
  fr: {
    intro: 'Montants du référentiel du réseau (catalogue des postes), hors TVA.',
    surf: (s: string) => ` Ramenés à la surface du Point de Vente (${s} m²) pour le bâtiment.`,
    recapBat: 'Bâtiment · dépend du local', recapMat: 'Matériel · forfait du réseau', recapEns: 'Enseigne',
    parM2: (x: string) => `soit ${x} € / m²`, dontLeasing: (x: string) => `dont ${x} finançables en leasing`, charte: 'Charte de l’Enseigne',
    titreA: 'A. Finition et aménagement du bâtiment', sousA: 'travaux fixés au local : ils varient avec son état',
    titreB: 'B. Matériel et équipements', sousB: 'même liste dans chaque Point de Vente',
    titreC: 'C. Identité de l’Enseigne',
    poste: 'Poste', detail: 'Détail', precisions: 'Précisions', financement: 'Financement', montant: 'Coût estimé HT',
    credit: 'Crédit', leasing: 'Leasing', stA: 'Sous-total bâtiment', stB: 'Sous-total matériel', stC: 'Sous-total enseigne',
    total: 'Total estimé HT (bâtiment + matériel + enseigne)',
    rappro: 'Rapprochement avec l’investissement global (annexe 0)',
    rapproIntro: 'L’annexe 8 ne détaille que l’aménagement. L’investissement global du dossier d’implantation comprend aussi les postes ci-dessous.',
    rapproAmen: 'Aménagement, matériel et enseigne (ci-dessus)', rapproEcart: 'Ajustements propres au dossier (surfaces, devis, provision)',
    rapproTotal: 'Investissement global du dossier d’implantation (annexe 0)',
  },
  nl: {
    intro: 'Bedragen uit het referentiekader van het netwerk (catalogus van de posten), excl. btw.',
    surf: (s: string) => ` Voor het gebouw herleid tot de oppervlakte van het Verkooppunt (${s} m²).`,
    recapBat: 'Gebouw · afhankelijk van het pand', recapMat: 'Materiaal · forfait van het netwerk', recapEns: 'Uithangbord',
    parM2: (x: string) => `of ${x} € / m²`, dontLeasing: (x: string) => `waarvan ${x} te financieren via leasing`, charte: 'Charter van het Uithangbord',
    titreA: 'A. Afwerking en inrichting van het gebouw', sousA: 'werken die aan het pand vastzitten: ze variëren met de staat ervan',
    titreB: 'B. Materiaal en uitrusting', sousB: 'dezelfde lijst in elk Verkooppunt',
    titreC: 'C. Identiteit van het Uithangbord',
    poste: 'Post', detail: 'Detail', precisions: 'Details', financement: 'Financiering', montant: 'Geschatte kost excl. btw',
    credit: 'Krediet', leasing: 'Leasing', stA: 'Subtotaal gebouw', stB: 'Subtotaal materiaal', stC: 'Subtotaal uithangbord',
    total: 'Geschat totaal excl. btw (gebouw + materiaal + uithangbord)',
    rappro: 'Aansluiting op de totale investering (bijlage 0)',
    rapproIntro: 'Bijlage 8 geeft enkel de inrichting in detail. De totale investering van het inplantingsdossier omvat ook de onderstaande posten.',
    rapproAmen: 'Inrichting, materiaal en uithangbord (hierboven)', rapproEcart: 'Aanpassingen eigen aan het dossier (oppervlakten, offertes, provisie)',
    rapproTotal: 'Totale investering van het inplantingsdossier (bijlage 0)',
  },
}

const nb = (n: number, lang: Lang) => new Intl.NumberFormat(lang === 'nl' ? 'nl-BE' : 'fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n))
const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]!))
const natureDe = (p: ImplRefPoste): NatureAnnexe8 => (p.annexe8 ?? '') as NatureAnnexe8
/** Les libellés à traduire (postes et lignes du catalogue cités par l'annexe). */
export function libellesAnnexe8(ref: ImplReseau | null | undefined): string[] {
  if (!ref) return []
  const l: string[] = []
  for (const p of ref.postes) if (natureDe(p)) { l.push(p.libelle); for (const x of p.lignes) l.push(x.produit) } else if (posteBrut(p) > 0) l.push(p.libelle)
  return [...new Set(l.filter((x) => x.trim()))]
}

/** Le contenu de l'annexe 8 (tableaux, pas de flexbox : wkhtmltopdf). Null : pas de référentiel lisible. */
export function amenagementHtml(ref: ImplReseau | null | undefined, surface: number | null, lang: Lang = 'fr', trad: Record<string, string> = {}, invest: number | null = null): string | null {
  if (!ref?.postes?.some((p) => natureDe(p))) return null
  const t = T[lang]
  const L = (s: string) => (lang === 'nl' ? trad[s] || s : s)
  const bat = ref.postes.filter((p) => natureDe(p) === 'batiment')
  const mat = ref.postes.filter((p) => natureDe(p) === 'materiel')
  const ens = ref.postes.filter((p) => natureDe(p) === 'enseigne')
  const tot = (ps: ImplRefPoste[]) => ps.reduce((s, p) => s + posteBrut(p), 0)
  const totA = tot(bat), totB = tot(mat), totC = tot(ens)
  const leasing = tot(mat.filter((p) => p.financement === 'leasing'))
  const e = (n: number) => `${nb(n, lang)} €`
  const N = 'text-align:right;white-space:nowrap'
  const G = 'background:#F6F3EE'
  const cel = (x: string, st = '') => `<td${st ? ` style="${st}"` : ''}>${x}</td>`
  const sous = (lib: string, val: number, span: number) => `<tr><td colspan="${span}" style="${G}"><strong>${lib}</strong></td><td style="${N};${G}"><strong>${e(val)}</strong></td></tr>`
  const tete = (cols: [string, boolean][]) => `<thead><tr>${cols.map(([c, d]) => `<td style="${G}${d ? `;${N}` : ''}"><strong>${c}</strong></td>`).join('')}</tr></thead>`
  const precisions = (p: ImplRefPoste) => p.lignes.map((l) => L(l.produit)).filter(Boolean).slice(0, 6).join(', ')

  const s = surface && surface > 0 ? surface : 0
  let h = `<p>${t.intro}${s ? t.surf(nb(s, lang)) : ''}</p>\n`
  const caseRecap = (titre: string, val: string, sousTitre: string) =>
    `<td style="width:33.3%;vertical-align:top;padding:2.5mm 3mm"><span style="font-size:8pt;text-transform:uppercase;letter-spacing:.04em;color:#6b6660">${titre}</span><br><strong style="font-size:12pt">${val}</strong><br><span style="font-size:8pt;color:#6b6660">${sousTitre}&nbsp;</span></td>`
  h += '<table style="margin-bottom:5mm;page-break-inside:avoid"><tr>'
    + caseRecap(t.recapBat, e(totA), s ? t.parM2(nb(totA / s, lang)) : '')
    + caseRecap(t.recapMat, e(totB), leasing > 0 ? t.dontLeasing(e(leasing)) : '')
    + caseRecap(t.recapEns, e(totC), t.charte)
    + '</tr></table>\n'

  if (bat.length) {
    h += `<p class="dip-intro"><strong>${t.titreA}</strong> <span style="color:#6b6660">(${t.sousA})</span></p>\n`
    h += `<table>${tete([[t.poste, false], [t.detail, false], [t.montant, true]])}<tbody>`
    for (const p of bat) {
      if (!p.lignes.length) { h += `<tr>${cel(esc(L(p.libelle)))}${cel('')}${cel(e(posteBrut(p)), N)}</tr>`; continue }
      p.lignes.forEach((l, i) => {
        h += `<tr>${cel(i === 0 ? esc(L(p.libelle)) : '')}${cel(esc(L(l.produit)))}${cel(e(l.qty * l.prixNet), N)}</tr>`
      })
    }
    h += sous(t.stA, totA, 2) + '</tbody></table>\n'
  }
  const tableForfait = (titre: string, sousTitre: string, ps: ImplRefPoste[], total: number, lib: string, fin: boolean) => {
    if (!ps.length) return ''
    let x = `<p class="dip-intro"><strong>${titre}</strong>${sousTitre ? ` <span style="color:#6b6660">(${sousTitre})</span>` : ''}</p>\n`
    x += `<table>${tete([[t.poste, false], [t.precisions, false], ...(fin ? [[t.financement, false] as [string, boolean]] : []), [t.montant, true]])}<tbody>`
    for (const p of ps) x += `<tr>${cel(esc(L(p.libelle)))}${cel(`<span style="font-size:8.5pt">${esc(precisions(p))}</span>`)}${fin ? cel(p.financement === 'leasing' ? t.leasing : t.credit) : ''}${cel(e(posteBrut(p)), N)}</tr>`
    return x + sous(lib, total, fin ? 3 : 2) + '</tbody></table>\n'
  }
  h += tableForfait(t.titreB, t.sousB, mat, totB, t.stB, true)
  h += tableForfait(t.titreC, '', ens, totC, t.stC, false)
  h += `<table style="page-break-inside:avoid"><tr><td style="background:#8D1D2C;color:#fff"><strong>${t.total}</strong></td><td style="background:#8D1D2C;color:#fff;${N}"><strong>${e(totA + totB + totC)}</strong></td></tr></table>\n`
  // Rapprochement (DIP v50, observations du candidat de Dour) : annexe 8 + postes hors annexe 8 = investissement de l'annexe 0.
  if (invest && invest > 0) {
    const hors = ref.postes.filter((p) => !natureDe(p) && posteBrut(p) > 0)
    const somme = totA + totB + totC + tot(hors)
    const ecart = invest - somme
    let r = `<div style="page-break-inside:avoid"><p class="dip-intro" style="margin-top:5mm"><strong>${t.rappro}</strong></p>\n<p>${t.rapproIntro}</p>\n`
    r += `<table><tbody><tr>${cel(t.rapproAmen)}${cel(e(totA + totB + totC), N)}</tr>`
    for (const p of hors) r += `<tr>${cel(esc(L(p.libelle)))}${cel(e(posteBrut(p)), N)}</tr>`
    if (Math.abs(ecart) >= 1) r += `<tr>${cel(t.rapproEcart)}${cel((ecart < 0 ? '− ' : '') + e(Math.abs(ecart)), N)}</tr>`
    r += `<tr><td style="${G}"><strong>${t.rapproTotal}</strong></td><td style="${N};${G}"><strong>${e(invest)}</strong></td></tr></tbody></table></div>\n`
    h += r
  }
  return h
}
