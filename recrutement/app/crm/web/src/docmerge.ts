import type { PortalProfile } from './data'
import type { ImplReseau } from './api'
import { amenagementHtml, MARQUE_AMENAGEMENT } from './amenagement'

/** Placeholders {{ key }} (documenté) ou { key } (e-mails d'étape). */
export const PLACEHOLDER_RE = /\{\{\s*([\w.-]+)\s*\}\}|\{\s*([\w.-]+)\s*\}/g
export const escapeHtml = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string))

/** Remplace les {{clé}} / {clé} par leur valeur (échappée). */
export const mergeDoc = (body: string, values: Record<string, string>): string =>
  body.replace(PLACEHOLDER_RE, (m, k1: string, k2: string) => {
    const k = k1 ?? k2
    return k in values ? escapeHtml(values[k]) : m
  })

/* ---- Paragraphes conditionnels : <section data-si="clé=valeur">…</section>
 * Le bloc ne reste que si la variable vaut cette valeur (casse et accents
 * ignorés) — ex. l'article 20 du contrat, « société constituée » ou « en
 * formation ». Pas d'imbrication. L'éditeur (mergeDoc) garde tous les blocs. */
const SI_RE = /<section data-si="([\w.-]+)=([^"]*)">([\s\S]*?)<\/section>/g
const sansAccent = (s: string) => s.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
export const appliquerSi = (body: string, values: Record<string, string>): string =>
  body.replace(SI_RE, (_m, k: string, v: string, inner: string) => (sansAccent(values[k] ?? '') === sansAccent(v) ? inner : ''))
/** Valeurs possibles de chaque variable de condition, dans l'ordre du texte. */
export const conditionsDe = (body: string): Record<string, string[]> => {
  const out: Record<string, string[]> = {}
  const re = new RegExp(SI_RE.source, 'g')
  let m: RegExpExecArray | null
  while ((m = re.exec(body))) { const l = (out[m[1]] ??= []); if (!l.includes(m[2])) l.push(m[2]) }
  return out
}

/** Comme mergeDoc, mais une clé inconnue devient VIDE au lieu de rester en
 *  clair — pour les rendus finaux (panneau d'étape, génération). L'éditeur,
 *  lui, garde le placeholder visible et signale la variable comme inconnue. */
export const mergeDocStrict = (body: string, values: Record<string, string>): string =>
  appliquerSi(body, values).replace(PLACEHOLDER_RE, (_m, k1: string, k2: string) => {
    const k = k1 ?? k2
    return k in values ? escapeHtml(values[k]) : ''
  })

/* ---- Langue d'un document généré (client, 31 oct. 2026 : « tous les documents du
 * Registre légal doivent être bilingues, un en FR et un en NL, selon la langue du
 * candidat »). Un modèle porte un corps français (`body`) et, s'il existe, un corps
 * néerlandais (`bodyNl`) au même squelette et aux mêmes variables ; le candidat
 * néerlandophone reçoit le second. Sans version NL, le français sert et c'est dit.
 * Les clés techniques (data-si, valeurs de condition) restent françaises : les
 * conditions s'évaluent sur les valeurs brutes, l'affichage traduit les quelques
 * valeurs énumérées (civilité, mode de remise). */
export type LangDoc = 'fr' | 'nl'
export const langDocDe = (l?: string | null): LangDoc => (l === 'nl' ? 'nl' : 'fr')
/** Le corps à employer et la langue RÉELLE du rendu (fr quand la version NL manque). */
export const corpsModele = (t: { body: string; bodyNl?: string | null }, lang: LangDoc): { body: string; lang: LangDoc } =>
  lang === 'nl' && (t.bodyNl ?? '').trim() ? { body: t.bodyNl as string, lang: 'nl' } : { body: t.body, lang: 'fr' }
/** Le nom du document dans la langue du rendu (« DIP · Bijlage 1 — … »), le français à défaut. */
export const nomModele = (t: { name: string; nameNl?: string | null }, lang: LangDoc): string =>
  lang === 'nl' && (t.nameNl ?? '').trim() ? (t.nameNl as string) : t.name
const VALEURS_NL: Record<string, Record<string, string>> = {
  civilite: { madame: 'Mevrouw', monsieur: 'De heer' },
  civilite_2: { madame: 'Mevrouw', monsieur: 'De heer' },
  mode_remise: { 'en main propre': 'persoonlijk overhandigd', 'par e-mail': 'per e-mail', 'par courrier recommande': 'per aangetekende zending', 'par courrier recommandé': 'per aangetekende zending' },
}
/** Les valeurs telles qu'elles s'écrivent dans le document : en NL, les énumérations connues sont traduites. */
export const valeursAffichees = (values: Record<string, string>, lang: LangDoc): Record<string, string> => {
  if (lang !== 'nl') return values
  const out = { ...values }
  for (const [k, m] of Object.entries(VALEURS_NL)) {
    const v = (out[k] ?? '').trim().toLowerCase()
    if (v && m[v]) out[k] = m[v]
  }
  return out
}
/** Le rendu final d'un corps : conditions évaluées sur les valeurs brutes, texte fusionné avec les valeurs affichées. */
export const rendreDoc = (body: string, values: Record<string, string>, lang: LangDoc): string =>
  lang === 'nl' ? mergeDocStrict(appliquerSi(body, values), valeursAffichees(values, lang)) : mergeDocStrict(body, values)

export const keysInBody = (body: string): string[] => {
  const set = new Set<string>()
  let m: RegExpExecArray | null
  const re = new RegExp(PLACEHOLDER_RE.source, 'g')
  while ((m = re.exec(body))) set.add(m[1] ?? m[2])
  return [...set]
}

/** Mise en page par défaut — charte « L'Atelier By · Lettres & Documents » (version autonome).
 *  `{{contenu}}` = emplacement du texte du modèle ; `{{logo}}` = URL du logo. */
export const DEFAULT_DOC_LAYOUT = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>
:root{
  --doc-pad-x:22mm; --doc-pad-top:18mm; --doc-pad-bottom:16mm;
  --primary:#8D1D2C; --secondary:#6b4420; --surface:#ffffff; --bg:#F4EFE8; --bg2:#F9F6F1;
  --text:#232220; --text2:#8A847C; --rule:rgba(35,34,32,.14); --rule-strong:rgba(35,34,32,.24);
  --font-ui:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif; --font-accent:'Segoe Script','Bradley Hand',cursive;
  --logo:url("{{logo}}");
}
@page{ size:A4; margin:0; }
*{ box-sizing:border-box; }
body.doc-desk{ background:var(--bg); margin:0; padding:24px 0; display:flex; flex-direction:column; align-items:center; }
.doc-page{ position:relative; width:210mm; min-height:297mm; padding:var(--doc-pad-top) var(--doc-pad-x) var(--doc-pad-bottom); background:var(--surface); color:var(--text); font-family:var(--font-ui); font-size:12pt; line-height:1.55; display:flex; flex-direction:column; box-shadow:0 2px 18px rgba(34,34,34,.10); border-left:1.6mm solid var(--primary); }
.doc-head{ display:flex; align-items:flex-start; justify-content:space-between; gap:10mm; padding-bottom:5mm; border-bottom:.4mm solid var(--rule); margin-bottom:10mm; }
.doc-head__logo{ width:34mm; height:calc(34mm * .2); background:var(--logo) left center/contain no-repeat; flex:0 0 auto; }
.doc-head__from{ text-align:right; font-size:9pt; line-height:1.45; color:var(--text2); }
.doc-head__from strong{ display:block; font-weight:600; color:var(--text); }
.doc-body{ flex:1 1 auto; }
.doc-body h1,.doc-title{ font-size:24pt; font-weight:700; line-height:1.15; letter-spacing:-.01em; margin:0 0 6mm; }
.doc-body h2{ font-size:15pt; font-weight:700; line-height:1.25; margin:10mm 0 3mm; }
.doc-body h3{ font-size:12.5pt; font-weight:600; margin:6mm 0 2mm; }
.doc-body p{ margin:0 0 6mm; }
.doc-body p.doc-lead{ font-size:13pt; }
.doc-kicker{ font-size:9pt; text-transform:uppercase; letter-spacing:.14em; color:var(--primary); margin-bottom:3mm; }
.doc-to{ margin-bottom:6mm; line-height:1.45; }
.doc-to__role{ display:block; font-size:9pt; text-transform:uppercase; letter-spacing:.14em; color:var(--text2); margin-bottom:1.5mm; }
.doc-place{ text-align:right; font-size:9pt; color:var(--text2); margin-bottom:10mm; }
.doc-subject{ margin-bottom:6mm; font-weight:600; }
.doc-subject::before{ content:"Objet — "; color:var(--primary); }
.doc-subject--bare::before{ content:none; }
.doc-body ul,.doc-body ol{ margin:0 0 6mm; padding-left:6mm; }
.doc-body li{ margin-bottom:1.5mm; font-weight:400; }
.doc-body ul{ list-style:none; padding-left:0; }
.doc-body ul>li{ position:relative; padding-left:6mm; }
.doc-body ul>li::before{ content:""; position:absolute; left:1mm; top:.42em; width:1.4mm; height:1.4mm; border-radius:50%; background:var(--primary); }
.doc-body a{ color:var(--primary); text-decoration:none; border-bottom:.3mm solid color-mix(in srgb,var(--primary) 35%,transparent); }
.doc-hr{ border:none; border-top:.4mm solid var(--rule); margin:10mm 0; }
.doc-note{ background:var(--bg2); border:.3mm solid var(--rule); border-radius:6px; padding:5mm 6mm; margin:0 0 6mm; font-size:11pt; }
.doc-note__title{ font-size:9pt; font-weight:600; text-transform:uppercase; letter-spacing:.14em; color:var(--text2); margin-bottom:2mm; }
.doc-quote{ margin:0 0 6mm; padding-left:6mm; border-left:.8mm solid var(--secondary); font-style:italic; }
.doc-facts{ display:grid; grid-template-columns:42mm 1fr; gap:2mm 5mm; margin:0 0 6mm; font-size:11pt; }
.doc-facts dt{ font-size:9pt; text-transform:uppercase; letter-spacing:.14em; color:var(--text2); }
.doc-facts dd{ margin:0; }
.doc-table{ width:100%; border-collapse:collapse; font-size:11pt; margin:0 0 6mm; }
.doc-table th{ text-align:left; font-size:9pt; font-weight:600; text-transform:uppercase; letter-spacing:.14em; color:var(--text2); padding:0 0 2mm; border-bottom:.4mm solid var(--rule-strong); }
.doc-table td{ padding:2.5mm 0; border-bottom:.3mm solid var(--rule); vertical-align:top; }
.doc-table .num{ text-align:right; white-space:nowrap; }
.doc-table tfoot td{ border-top:.4mm solid var(--rule-strong); border-bottom:none; font-weight:600; color:var(--primary); padding-top:3mm; }
.doc-sign{ margin-top:10mm; display:flex; flex-direction:column; gap:1.5mm; align-items:flex-start; }
.doc-sign--right{ align-items:flex-end; text-align:right; }
.doc-sign__name{ font-family:var(--font-accent); font-size:18pt; line-height:1.1; }
.doc-sign__role{ font-size:9pt; color:var(--text2); }
.doc-spacer{ flex:1 1 auto; }
.doc-foot{ margin-top:10mm; padding-top:4mm; border-top:.3mm solid var(--rule); display:flex; align-items:flex-end; justify-content:space-between; gap:5mm; font-size:7.5pt; line-height:1.5; color:var(--text2); }
.doc-foot__legal{ max-width:120mm; }
.doc-foot__mark{ width:18mm; height:calc(18mm * .2); background:var(--logo) right bottom/contain no-repeat; opacity:.45; flex:0 0 auto; }
.doc-muted{ color:var(--text2); } .doc-accent{ color:var(--primary); }
@media print{
  body.doc-desk{ background:none; padding:0; display:block; }
  .doc-page{ height:auto; box-shadow:none; break-after:page; }
  .doc-page:last-child{ break-after:auto; }
  *{ -webkit-print-color-adjust:exact; print-color-adjust:exact; }
  li,tr,.doc-note,.doc-sign{ break-inside:avoid; }
}
@media screen and (max-width:820px){ body.doc-desk{ padding:12px; align-items:flex-start; overflow-x:auto; } }
</style></head><body class="doc-desk"><article class="doc-page">
<header class="doc-head"><div class="doc-head__logo"></div><div class="doc-head__from"><strong>L'Atelier By</strong>Recrutement franchise<br>franchise@atelierby.be</div></header>
<main class="doc-body">
{{contenu}}
</main>
<div class="doc-spacer"></div>
<footer class="doc-foot"><div class="doc-foot__legal">L'Atelier By — Recrutement franchise · Ce document est émis par L'Atelier By.</div><div class="doc-foot__mark"></div></footer>
</article></body></html>`

/** Sauts de page de TOUT document imprimé (client, oct. 2026 : « attention vraiment aux
 *  sauts de page ») — glissé en tête, une mise en page peut le contredire :
 *  · la page de la mise en page (.doc-page) répète ses marges sur chaque feuille
 *    (box-decoration-break) : avec @page{margin:0}, à partir de la 2e page le texte
 *    s'imprimait au ras du papier, en haut comme en bas ;
 *  · un titre ne reste jamais seul en bas de page, pas de ligne isolée en haut ou en bas
 *    (orphelines / veuves), l'en-tête d'un tableau se répète sur chaque page. */
const PRINT_PAGES = '<style id="doc-pages">@media print{'
  + '.doc-page{box-decoration-break:clone;-webkit-box-decoration-break:clone}'
  + 'p,li,td{orphans:3;widows:3}'
  + 'h1,h2,h3,h4,h5,.doc-title,.doc-subject{break-after:avoid;page-break-after:avoid;break-inside:avoid}'
  + 'p:has(+ul),p:has(+ol),p:has(+table){break-after:avoid;page-break-after:avoid}'
  + 'thead{display:table-header-group}'
  + '}</style>'

/** N° de page « n / N » en bas à droite, pour une mise en page de la charte (marges en
 *  variables --doc-pad-*, la nôtre et celle enregistrée en production) : 10 mm de marge de
 *  papier en haut et en bas, retirés du padding de la page (rien ne bouge), et une page
 *  d'une feuille reste d'une feuille (min-height). Glissé APRÈS les styles de la mise en page. */
const PRINT_NUMEROS = '<style id="doc-numeros">@media print{'
  + '@page{margin:10mm 0;@bottom-right{content:counter(page) " / " counter(pages);font:7.5pt -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#8A847C;margin-right:22mm}}'
  + '.doc-page{padding-top:max(0mm,calc(var(--doc-pad-top) - 10mm));padding-bottom:max(0mm,calc(var(--doc-pad-bottom) - 10mm));min-height:277mm}'
  + '}</style>'

/** Pied « Paraphe des parties » (DIP, contrat — client, oct. 2026 : « un footer où je peux
 *  signer sur toutes les pages, comme dans le fichier Word ») : le bloc .doc-paraphe du
 *  texte (« Paraphe des parties : » + une case par partie) se répète en bas de CHAQUE
 *  feuille à l'impression (position fixe ; la page réserve sa place) ; à l'écran il reste
 *  à la fin du document. Un seul par impression : le premier — le DIP imprimé avec ses
 *  annexes garde le sien. Glissé APRÈS les styles de la mise en page. */
const RE_PARAPHE = /<div class="doc-paraphe"[^>]*>[\s\S]*?<\/table>\s*<\/div>/g
const printParaphe = (numeros: boolean) => '<style id="doc-paraphe">'
  + '.doc-paraphe{margin:8mm 0 0;font:8pt/1.3 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#555;break-inside:avoid;text-align:left}'
  + '.doc-paraphe p{margin:0 0 1.2mm!important;font-size:8pt!important;line-height:1.3!important;color:#555!important;text-align:left!important}'
  + '.doc-paraphe table{border-collapse:collapse!important;width:auto!important;margin:0!important;font-size:6.5pt!important}'
  + '.doc-paraphe th,.doc-paraphe td{border:.25mm solid #000!important;width:32mm;min-width:32mm;padding:.5mm 1mm!important;text-align:center!important;font-weight:400!important;font-size:6.5pt!important;color:#808080!important;background:none!important}'
  + '.doc-paraphe td{height:7.8mm}'
  + '@media print{.doc-paraphe{position:fixed;left:var(--doc-pad-x,22mm);bottom:' + (numeros ? '0' : '10mm') + ';margin:0;background:#fff}'
  + '.doc-page{padding-bottom:' + (numeros ? '24mm' : '34mm') + '!important}}'
  + '</style>'

/** Pied « Vertaling » des documents traduits (DIP NL) : le paragraphe `.doc-traduction-pied` est masqué à l'écran
 *  et se répète en bas de CHAQUE feuille à l'impression, à gauche, au-dessus du paraphe s'il y en a un et sans
 *  toucher au n° de page (à droite). Injecté seulement si le contenu porte le marqueur. */
const printTraduction = (numeros: boolean, paraphe: boolean) => '<style id="doc-traduction">'
  + '.doc-traduction-pied{display:none}'
  + '@media print{.doc-traduction-pied{display:block;position:fixed;left:var(--doc-pad-x,22mm);right:48mm;bottom:' + (paraphe ? (numeros ? '16mm' : '26mm') : (numeros ? '0' : '10mm')) + ';margin:0;background:#fff;'
  + 'font:7.5pt/1.3 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#8A847C;text-align:left}'
  + '.doc-page{padding-bottom:' + (paraphe ? (numeros ? '34mm' : '44mm') : (numeros ? '12mm' : '22mm')) + '!important}}'
  + '</style>'

/** URL absolue du logo (résout img/logo.png selon le contexte). */
const logoUrl = (): string => {
  try { return new URL('img/logo.png', document.baseURI).href } catch { return 'img/logo.png' }
}
/** Injecte le contenu (déjà fusionné) dans la mise en page ; supporte {{contenu}}/{contenu} et {{logo}}.
 *  Un document COMPLET (<!doctype…/<html…, ex. HTML importé avec son propre
 *  style A4) porte sa propre mise en page : il est rendu tel quel. */
const LAYOUT_NL: [string, string][] = [
  ['Recrutement franchise', 'Rekrutering franchise'],
  ["Ce document est émis par L'Atelier By.", "Dit document wordt uitgegeven door L'Atelier By."],
  ['Objet — ', 'Betreft: '],
]
export const applyLayout = (layout: string | null | undefined, content: string, lang: LangDoc = 'fr'): string => {
  if (/^\s*(<!doctype|<html)/i.test(content)) return content
  let l = ((layout ?? '').trim() || DEFAULT_DOC_LAYOUT).replace(/\{\{?\s*logo\s*\}?\}/g, logoUrl())
  if (lang === 'nl') {
    // la mise en page dans la langue du document : phrases connues de la charte, langue de la page
    l = l.replace(/<html lang="fr"/i, '<html lang="nl"')
    for (const [a, b] of LAYOUT_NL) l = l.split(a).join(b)
  }
  l = /<head(\s[^>]*)?>/i.test(l) ? l.replace(/<head(\s[^>]*)?>/i, (h) => h + PRINT_PAGES) : PRINT_PAGES + l
  const numeros = /var\(--doc-pad-top\)/.test(l) && !/@(bottom|top)-/.test(l) && /<\/head>/i.test(l)
  if (numeros) l = l.replace(/<\/head>/i, (h) => PRINT_NUMEROS + h)
  if (content.includes('class="doc-paraphe"')) {
    let n = 0
    content = content.replace(RE_PARAPHE, (m) => (n++ ? '' : m))
    l = /<\/head>/i.test(l) ? l.replace(/<\/head>/i, (h) => printParaphe(numeros) + h) : printParaphe(numeros) + l
  }
  if (content.includes('class="doc-traduction-pied"')) {
    const st = printTraduction(numeros, content.includes('class="doc-paraphe"'))
    l = /<\/head>/i.test(l) ? l.replace(/<\/head>/i, (h) => st + h) : st + l
  }
  return /\{\{?\s*contenu\s*\}?\}/.test(l) ? l.replace(/\{\{?\s*contenu\s*\}?\}/, () => content) : (l + '\n' + content)
}

/* ---- Import d'un « bundle » HTML auto-extractible ----
 * Certains exports (fichiers d'export d'outils de mise en page) sont des pages
 * qui reconstruisent le vrai document en JavaScript : le contenu est dans
 * <script type="__bundler/template"> (chaîne JSON) et les ressources (logo,
 * polices…) dans <script type="__bundler/manifest"> (base64, souvent gzip).
 * À l'import on reconstruit un document AUTONOME : ressources inlinées en
 * data:, scripts d'outillage retirés — le résultat s'édite, se prévisualise
 * et s'imprime sans JavaScript. Un fichier HTML ordinaire ressort tel quel. */
const b64ToBytes = (b64: string): Uint8Array => Uint8Array.from(atob(b64), (c) => c.charCodeAt(0))
const bytesToB64 = (u: Uint8Array): string => {
  let bin = ''
  for (let i = 0; i < u.length; i += 0x8000) bin += String.fromCharCode(...u.subarray(i, i + 0x8000))
  return btoa(bin)
}
const gunzipB64 = async (b64: string): Promise<string | null> => {
  if (typeof DecompressionStream === 'undefined') return null
  try {
    const ds = new DecompressionStream('gzip')
    const buf = await new Response(new Blob([b64ToBytes(b64) as unknown as BlobPart]).stream().pipeThrough(ds)).arrayBuffer()
    return bytesToB64(new Uint8Array(buf))
  } catch { return null }
}
export async function unbundleHtml(src: string): Promise<string> {
  const part = (t: string): string | null => {
    const m = new RegExp('<script type="__bundler/' + t + '"[^>]*>([\\s\\S]*?)<\\/script>').exec(src)
    return m ? m[1].trim() : null
  }
  const tplRaw = part('template')
  if (!tplRaw) return src
  try {
    let html = JSON.parse(tplRaw) as string
    const man = JSON.parse(part('manifest') ?? '{}') as Record<string, { mime?: string; data?: string; compressed?: boolean }>
    const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'
    const cache = new Map<string, string | null>()
    const dataUri = async (id: string): Promise<string | null> => {
      if (cache.has(id)) return cache.get(id)!
      const r = man[id]
      let out: string | null = null
      if (r?.data && !/javascript|ecmascript/i.test(r.mime ?? '')) {
        const b64 = r.compressed ? await gunzipB64(r.data) : r.data
        if (b64) out = `data:${r.mime || 'application/octet-stream'};base64,${b64}`
      }
      cache.set(id, out)
      return out
    }
    // Résolution AVANT remplacement (les remplacements de String.replace ne peuvent pas être async).
    const ids = new Set<string>()
    for (const m of html.matchAll(new RegExp('(?:src|href)="(' + UUID + ')"', 'g'))) ids.add(m[1])
    for (const m of html.matchAll(new RegExp('url\\((["\']?)(' + UUID + ')\\1\\)', 'g'))) ids.add(m[2])
    for (const id of ids) await dataUri(id)
    html = html.replace(new RegExp('(src|href)="(' + UUID + ')"', 'g'), (m0, attr: string, id: string) => {
      const u = cache.get(id)
      return u ? `${attr}="${u}"` : m0
    })
    html = html.replace(new RegExp('url\\((["\']?)(' + UUID + ')\\1\\)', 'g'), (m0, _q: string, id: string) => {
      const u = cache.get(id)
      return u ? `url(${u})` : m0
    })
    // Scripts du bundle : outillage d'export, jamais exécutés au rendu — retirés.
    html = html.replace(/<script\b[\s\S]*?<\/script\s*>/gi, '').replace(/<script\b[^>]*\/?>/gi, '')
    // Attribut SVG mangé par l'export (camelCase encodé) : viewBox restauré.
    html = html.replace(/sc-camel-view-box=/gi, 'viewBox=')
    // Géométrie de page : l'élément <doc-page> était dimensionné par le
    // runtime de l'outil (position absolue, taille A4 injectée en JS). Sans
    // lui la page s'effondre à 0 — on fixe l'A4 (794×1123 px @96 dpi) en CSS,
    // avec saut de page à l'impression.
    if (/<doc-page/i.test(html)) {
      const shim = '<style id="doc-page-shim">'
        + 'x-dc{display:block}'
        // :not(:defined) masquait la page tant que le runtime (retiré) n'avait
        // pas enregistré l'élément — on force l'affichage.
        + 'doc-page{display:block;visibility:visible!important;position:relative!important;left:0!important;top:0!important;width:794px;height:1123px;margin:0 auto;overflow:hidden;box-sizing:border-box}'
        + '@media print{@page{size:A4;margin:0}body{background:#fff}doc-page{margin:0;break-after:page}doc-page:last-of-type{break-after:auto}}'
        + '</style>'
      html = /<\/head>/i.test(html) ? html.replace(/<\/head>/i, () => shim + '</head>') : shim + html
    }
    return html
  } catch { return src }
}

/** Injecte des règles de saut de page dans la mise en page (avant chapitres H2 / sous-chapitres H3).
 *  S'applique à l'impression / au PDF ; renvoie la mise en page inchangée si aucune règle. */
export const withDocBreaks = (layout: string | null | undefined, chapters?: boolean, sub?: boolean): string => {
  const base = ((layout ?? '').trim() || DEFAULT_DOC_LAYOUT)
  if (!chapters && !sub) return base
  const rules: string[] = []
  if (chapters) rules.push('.doc-body h2{break-before:page;page-break-before:always;}', '.doc-body h2:first-of-type{break-before:auto;page-break-before:auto;}')
  if (sub) rules.push('.doc-body h3{break-before:page;page-break-before:always;}', '.doc-body h3:first-of-type{break-before:auto;page-break-before:auto;}')
  // Un titre qui suit un autre titre reste avec lui ; les documents du Registre légal (corps
  // `.dip` : DIP, annexes, contrat) n'ont pas de saut avant chaque section ni chaque article — le
  // PDF du serveur n'en garde que devant les grands titres (docpdf_sauts, lib/docpdf.php).
  rules.push('.doc-body h1+h2,.doc-body h2+h2,.doc-body h1+h3,.doc-body h2+h3,.doc-body h3+h3{break-before:auto;page-break-before:auto;}',
    '.doc-body .dip h2,.doc-body .dip h3{break-before:auto;page-break-before:auto;}')
  const style = `<style id="doc-breaks">${rules.join('')}</style>`
  return /<\/head>/i.test(base) ? base.replace(/<\/head>/i, () => style + '</head>') : style + base
}

/** Mise en page e-mail par défaut — charte, compatible messageries (tableaux + styles en ligne).
 *  `{{contenu}}` = corps de l'e-mail ; `{{logo}}` = URL du logo. */
export const DEFAULT_MAIL_LAYOUT = `<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"><style>{{police}}</style></head>
<body style="margin:0;padding:0;background:#F4EFE8;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE8;">
<tr><td align="center" style="padding:24px 12px;">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border-top:4px solid #8D1D2C;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <tr><td style="padding:28px 32px 8px;">
      <img src="{{logo}}" alt="L'Atelier By" width="150" style="display:block;border:0;height:auto;max-width:150px;">
    </td></tr>
    <tr><td style="padding:14px 32px 28px;color:#232220;font-size:15px;line-height:1.6;">
      {{contenu}}
    </td></tr>
    <tr><td style="padding:18px 32px;background:#F9F6F1;border-top:1px solid #ececec;color:#8A847C;font-size:12px;line-height:1.5;">
      <strong style="color:#232220;">L'Atelier By</strong> — Recrutement franchise<br>
      <a href="mailto:franchise@atelierby.be" style="color:#8D1D2C;text-decoration:none;">franchise@atelierby.be</a>
    </td></tr>
  </table>
  <div style="color:#B8B2A8;font-size:11px;padding:14px 0;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">Cet e-mail vous est adressé par L'Atelier By.</div>
</td></tr>
</table>
</body></html>`

/** Corps texte (avec sauts de ligne) → HTML e-mail : paragraphes, <br>, liens cliquables.
 *  Un bloc « 👉 Libellé : URL » seul sur sa ligne devient un bouton charte centré
 *  (même règle que text_to_email_html côté PHP — garder les deux synchronisés). */
/**
 * Libellé lisible d'un lien — MÊMES RÈGLES que mail_link_label() côté serveur.
 * L'aperçu de la fiche et le message réellement reçu doivent montrer la même
 * chose ; deux conversions divergentes, c'est un aperçu qui ment.
 */
// Libellés des boutons dans la langue du candidat — MÊMES textes que
// tr_dict() côté serveur (lib/traduction.php, clés btn.*).
const BTN = {
  formulaire: { fr: 'Ici notre formulaire', nl: 'Naar ons formulier', en: 'Open our form' },
  conversation: { fr: 'Ouvrir la conversation', nl: 'Het gesprek openen', en: 'Open the conversation' },
  calendrier: { fr: 'Ajouter à mon calendrier', nl: 'Toevoegen aan mijn agenda', en: 'Add to my calendar' },
  espace: { fr: 'Mon espace candidat', nl: 'Mijn kandidatenruimte', en: 'My candidate area' },
} as const
type LangMail = 'fr' | 'nl' | 'en'
const lm = (l?: string | null): LangMail => (l === 'nl' || l === 'en' ? l : 'fr')
export const mailLinkLabel = (url: string, lang?: string | null): string => {
  const u = url.replace(/&amp;/g, '&')
  const L = lm(lang)
  if (u.includes('form=') || u.includes('#q=')) return BTN.formulaire[L]
  if (u.includes('chat=')) return BTN.conversation[L]
  if (u.includes('calendar.google') || u.includes('/calendar/')) return BTN.calendrier[L]
  if (u.includes('espace-candidat') || u.includes('acces=')) return BTN.espace[L]
  try { return new URL(u).host.replace(/^www\./, '') } catch { return u }
}
/**
 * Couleur d'un lien — MÊMES RÈGLES que mail_link_colors() côté serveur.
 *
 * Deux familles, deux couleurs, parce qu'elles se ressemblaient trop : le
 * questionnaire de l'étape et l'accès à l'espace candidat produisaient un
 * bouton bordeaux identique, et on ne pouvait pas dire lequel on regardait.
 * Le questionnaire passe en apricot ; l'espace candidat garde le ruby.
 *
 * Le texte suit : blanc sur ruby, brun foncé sur apricot — du blanc sur
 * apricot tombe à 2,6:1 de contraste, illisible pour beaucoup de monde.
 */
export const mailLinkColors = (url: string): { bg: string; fg: string; texte: string } => {
  const u = url.replace(/&amp;/g, '&')
  // Même ordre que mailLinkLabel() : l'adresse d'un questionnaire contient
  // AUSSI « espace-candidat », c'est le questionnaire qui l'emporte.
  return u.includes('form=') || u.includes('#q=')
    ? { bg: '#E38A3C', fg: '#232220', texte: '#A75F16' }
    : { bg: '#8D1D2C', fg: '#ffffff', texte: '#8D1D2C' }
}
const mailBouton = (url: string, label: string): string => {
  const c = mailLinkColors(url)
  return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 20px;"><tr><td align="center"><a href="${escapeHtml(url)}" style="display:inline-block;width:300px;max-width:92%;box-sizing:border-box;text-align:center;background:${c.bg};color:${c.fg};text-decoration:none;font-weight:600;font-size:14px;padding:13px 18px;border-radius:999px;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">${escapeHtml(label)}</a></td></tr></table>`
}

export const textToEmailHtml = (text: string, lang?: string | null): string => {
  const html = text.trim().split(/\n{2,}/).map((raw) => {
    const t = raw.trim()
    if (t === '') return ''
    const m = /^👉\s*(.+?)\s*:\s*(https?:\/\/\S+)$/u.exec(t)
    if (m) return mailBouton(m[2], m[1])
    // Une ligne qui n'est QU'une adresse devient le même bouton.
    const seule = /^(https?:\/\/\S+)$/.exec(t)
    if (seule) return mailBouton(seule[1], mailLinkLabel(seule[1], lang))
    // Au fil du texte, le fond est blanc : c'est la couleur du TEXTE qui porte
    // le code, et l'apricot y serait trop pâle — sa version foncée tient le
    // contraste sans changer de famille.
    const esc = escapeHtml(t).replace(/(https?:\/\/[^\s<]+)/g,
      (u) => `<a href="${u}" style="color:${mailLinkColors(u).texte};font-weight:600;">${escapeHtml(mailLinkLabel(u, lang))}</a>`)
    return `<p style="margin:0 0 14px;">${esc.replace(/\n/g, '<br>')}</p>`
  }).join('')
  return html || '<p style="margin:0;">&nbsp;</p>'
}

/** Injecte le contenu HTML dans la mise en page e-mail ; résout {{logo}} et {{contenu}}. */
const mailFontCss = (): string => {
  const b = location.origin
  return `@font-face{font-family:'Gotham';src:url('${b}/crm/fonts/Gotham_Regular_New.otf') format('opentype');font-weight:400;font-style:normal;}`
    + `@font-face{font-family:'Gotham';src:url('${b}/crm/fonts/Gotham_Medium.otf') format('opentype');font-weight:500 800;font-style:normal;}`
}
/** Le pied de la mise en page dans la langue du candidat — mêmes règles que
 *  mail_layout_lang() côté serveur : les phrases connues de la mise en page
 *  par défaut sont remplacées ; un texte personnalisé reste tel quel. */
export const layoutLangue = (layout: string, lang?: string | null): string => {
  const L = lm(lang)
  if (L === 'fr') return layout
  const t = {
    nl: [['Recrutement franchise', 'Rekrutering franchise'], ["Cet e-mail vous est adressé par L'Atelier By.", "Deze e-mail wordt u verstuurd door L'Atelier By."]],
    en: [['Recrutement franchise', 'Franchise recruitment'], ["Cet e-mail vous est adressé par L'Atelier By.", "This e-mail is sent to you by L'Atelier By."]],
  }[L]
  let out = layout.replace(/<html lang="fr"/, `<html lang="${L}"`)
  for (const [a, b] of t) out = out.split(a).join(b)
  return out
}
export const applyMailLayout = (layout: string | null | undefined, contentHtml: string, lang?: string | null): string => {
  const l = layoutLangue((layout ?? '').trim() || DEFAULT_MAIL_LAYOUT, lang).replace(/\{\{?\s*police\s*\}?\}/g, () => mailFontCss()).replace(/\{\{?\s*logo\s*\}?\}/g, () => logoUrl())
  return /\{\{?\s*contenu\s*\}?\}/.test(l) ? l.replace(/\{\{?\s*contenu\s*\}?\}/, () => contentHtml) : (l + '\n' + contentHtml)
}

export const todayFR = () => new Date().toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })
/** La date du jour écrite dans la langue du document (« 31 oktober 2026 »). */
export const todayLang = (lang: LangDoc = 'fr') => new Date().toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })
const eur = (n?: number | null) => (n === null || n === undefined) ? '' : new Intl.NumberFormat('fr-BE').format(n) + ' €'

export type MergeCtx = { name?: string; zone?: string; email?: string | null; phone?: string | null; portal?: PortalProfile | null; /** langue du document : la date du jour s'écrit dans cette langue */ lang?: LangDoc }
export type DocVar = { key: string; label?: string; source: string; required?: boolean; defaultValue?: string; /** valeur par défaut de la version néerlandaise du modèle */ defaultValueNl?: string }
/** La valeur par défaut d'une variable dans la langue du document (la NL quand elle existe). */
export const defautDe = (v: DocVar, lang: LangDoc = 'fr'): string => (lang === 'nl' && (v.defaultValueNl ?? '').trim() ? (v.defaultValueNl as string) : (v.defaultValue ?? ''))

/** Valeur automatique d'une source, ou null si saisie manuelle. */
export function autoValue(source: string, ctx: MergeCtx, stageName: string, user: string): string | null {
  const p = ctx.portal
  const name = (ctx.name ?? '').trim()
  switch (source) {
    case 'candidate.name': return name
    case 'candidate.firstName': return name.split(/\s+/)[0] ?? ''
    case 'candidate.email': return ctx.email ?? ''
    case 'candidate.phone': return ctx.phone ?? ''
    case 'candidate.zone': return ctx.zone ?? ''
    case 'candidate.stage': return stageName
    case 'candidate.age': return p?.age ? p.age + ' ans' : ''
    case 'candidate.dispo': return p?.dispo ?? ''
    case 'candidate.parcours': return p?.parcours ?? ''
    case 'candidate.expBoul': return p?.expBoul ?? ''
    case 'candidate.apport': return eur(p?.apport)
    case 'candidate.needBank': return p?.needBank ?? ''
    case 'candidate.needSubord': return p?.needSubord ?? ''
    case 'candidate.motivation': return p?.motivation ?? ''
    case 'system.today': return todayLang(ctx.lang ?? 'fr')
    case 'system.user': return user
    default: return null
  }
}

/** Résout toutes les variables auto d'un modèle ; une variable manuelle prend
 *  sa VALEUR PAR DÉFAUT (encodée dans le modèle), sinon reste vide. */
export function resolveDocValues(vars: DocVar[], ctx: MergeCtx, stageName: string, user: string): Record<string, string> {
  const out: Record<string, string> = {}
  for (const v of vars) {
    const a = autoValue(v.source, ctx, stageName, user)
    out[v.key] = (a !== null && a !== '') ? a : defautDe(v, ctx.lang ?? 'fr')
  }
  return out
}

export function missingRequired(vars: DocVar[], values: Record<string, string>): string[] {
  return vars.filter((v) => v.required && !(values[v.key] ?? '').trim()).map((v) => v.label || v.key)
}

/* ---- Registre système des variables de document (onglet Paramètres → Documents) ----
 * Une clé du registre est « reconnue » dans tout modèle sans déclaration : sa
 * valeur vient de la fiche candidat / du contexte à la génération. */
export type RegistryItem = { key: string; label: string; source: string }
export const DOC_REGISTRY: { cat: string; items: RegistryItem[] }[] = [
  { cat: 'Candidat', items: [
    { key: 'nom', label: 'Nom complet', source: 'candidate.name' },
    { key: 'prenom', label: 'Prénom', source: 'candidate.firstName' },
    { key: 'email', label: 'E-mail', source: 'candidate.email' },
    { key: 'telephone', label: 'Téléphone', source: 'candidate.phone' },
    { key: 'zone', label: 'Zone / emplacement', source: 'candidate.zone' },
    { key: 'age', label: 'Âge', source: 'candidate.age' },
    { key: 'disponibilite', label: 'Disponibilité', source: 'candidate.dispo' },
    { key: 'parcours', label: 'Parcours professionnel', source: 'candidate.parcours' },
    { key: 'experience', label: 'Expérience boulangerie', source: 'candidate.expBoul' },
    { key: 'apport', label: 'Apport (€)', source: 'candidate.apport' },
    { key: 'pret_bancaire', label: 'Prêt bancaire', source: 'candidate.needBank' },
    { key: 'pret_subordonne', label: 'Prêt subordonné', source: 'candidate.needSubord' },
    { key: 'motivation', label: 'Motivation', source: 'candidate.motivation' },
  ] },
  { cat: 'Parcours', items: [
    { key: 'etape', label: 'Étape courante', source: 'candidate.stage' },
  ] },
  { cat: 'Système', items: [
    { key: 'date', label: 'Date du jour', source: 'system.today' },
    { key: 'consultant', label: 'Consultant connecté', source: 'system.user' },
  ] },
]
export const REGISTRY_BY_KEY: Record<string, RegistryItem> = Object.fromEntries(
  DOC_REGISTRY.flatMap((g) => g.items).map((i) => [i.key, i])
)

/** Variables effectives d'un modèle : les déclarées + les clés du registre
 *  présentes dans le corps (reconnues sans déclaration). */
export function effectiveVars(body: string, declared: DocVar[]): DocVar[] {
  const have = new Set(declared.map((v) => v.key))
  const extra = keysInBody(body)
    .filter((k) => !have.has(k) && REGISTRY_BY_KEY[k])
    .map((k) => ({ key: k, label: REGISTRY_BY_KEY[k].label, source: REGISTRY_BY_KEY[k].source, required: false }))
  return [...declared, ...extra]
}

/* ---- Référentiel TF Buddy (annexe 9 du DIP) ----
 * <section data-tfbuddy="competences">…liste du modèle…</section> : remplacé à la
 * génération par les compétences de TF Buddy (Franchise Buddy, le référentiel vivant du
 * réseau) ; sans lecture, la liste du modèle reste. "formations" = les évaluations de
 * validation (FO-01…), rien sans lecture. Le référentiel est posé par tfbuddy.ts. */
type TfbRef = { at?: string; competences: { categorie: string; sousCategorie: string; nom: string; description: string; verification: string }[]; formations: { code: string; nom: string; sousCategorie: string; description: string }[] }
let tfbRef: TfbRef | null = null
export const poserTfbuddy = (r: TfbRef | null) => { tfbRef = r && r.competences.length ? r : null }
const tfbDate = (at?: string, lang: LangDoc = 'fr') => { const d = at ? new Date(at.replace(' ', 'T')) : null; return d && !isNaN(d.getTime()) ? d.toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) : '' }
/* Textes FIXES du code dans les documents (en-têtes de tableaux, phrases d'introduction
 * du référentiel TF Buddy et du budget) : dictionnaire relu, jamais d'IA. Les données
 * elles-mêmes (noms de compétences de TF Buddy, postes du référentiel) viennent de leurs
 * sources ; les postes du budget peuvent être traduits par le cache des traductions
 * (`poserTraductionsBudget`). */
const T: Record<string, { fr: string; nl: string }> = {
  tfbIntro1: { fr: 'Le Franchisé doit maîtriser l’ensemble des compétences ci-dessous : le référentiel du réseau L’Atelier By tenu dans Franchise Buddy, ', nl: 'De Franchisenemer moet alle onderstaande competenties beheersen: het referentiekader van het netwerk L’Atelier By, bijgehouden in Franchise Buddy, ' },
  tfbIntro2: { fr: ' compétences en ', nl: ' competenties in ' },
  tfbIntro3: { fr: ' domaines', nl: ' domeinen' },
  tfbAJour: { fr: ', à jour au ', nl: ', bijgewerkt op ' },
  tfbAutres: { fr: 'Autres', nl: 'Overige' },
  domaine: { fr: 'Domaine', nl: 'Domein' }, competence: { fr: 'Compétence', nl: 'Competentie' }, description: { fr: 'Description', nl: 'Beschrijving' },
  verification: { fr: 'Vérification : ', nl: 'Controle: ' },
  tfbEval: { fr: 'Évaluations de validation', nl: 'Validatie-evaluaties' },
  tfbEvalIntro: { fr: 'Les compétences sont validées par les évaluations suivantes, enregistrées dans Franchise Buddy.', nl: 'De competenties worden gevalideerd door de volgende evaluaties, geregistreerd in Franchise Buddy.' },
  code: { fr: 'Code', nl: 'Code' }, evaluation: { fr: 'Évaluation', nl: 'Evaluatie' },
  budVide: { fr: '[Chiffre d’affaires à maturité et progression annuelle à saisir.]', nl: '[Omzet op kruissnelheid en jaarlijkse groei in te vullen.]' },
  budHyp1: { fr: 'Hypothèses : chiffre d’affaires de la 5<sup>e</sup> année (maturité) : ', nl: 'Hypothesen: omzet van het 5<sup>e</sup> jaar (kruissnelheid): ' },
  budHyp2: { fr: ' € HT ; progression de ', nl: ' € excl. btw; groei van ' },
  budHyp3: { fr: ' par an (année 4 = année 5 ÷ ', nl: ' per jaar (jaar 4 = jaar 5 ÷ ' },
  budHyp4: { fr: ', et ainsi de suite). Montants en euros hors taxes, par an.', nl: ', enzovoort). Bedragen in euro exclusief btw, per jaar.' },
  poste: { fr: 'Poste', nl: 'Post' }, pctCa: { fr: '% du CA', nl: '% van de omzet' }, annee: { fr: 'Année ', nl: 'Jaar ' }, maturite: { fr: ' (maturité)', nl: ' (kruissnelheid)' },
  caHt: { fr: 'Chiffre d’affaires HT', nl: 'Omzet excl. btw' },
}
const tx = (k: keyof typeof T, lang: LangDoc) => T[k][lang]
const tfbCompetences = (r: TfbRef, lang: LangDoc): string => {
  // Une catégorie qui n'est qu'un numéro (« 1 », « 2 ») prend le nom de sa sous-catégorie.
  const groupes = new Map<string, TfbRef['competences']>()
  for (const c of r.competences) {
    const g = /^\d*$/.test(c.categorie.trim()) ? (c.sousCategorie || tx('tfbAutres', lang)) : c.categorie
    ;(groupes.get(g) ?? groupes.set(g, []).get(g)!).push(c)
  }
  const date = tfbDate(r.at, lang)
  let h = `<p>${tx('tfbIntro1', lang)}${r.competences.length}${tx('tfbIntro2', lang)}${groupes.size}${tx('tfbIntro3', lang)}${date ? `${tx('tfbAJour', lang)}${date}` : ''}.</p>\n`
  for (const [g, l] of groupes) {
    h += `<h3>${escapeHtml(g)}</h3>\n<table><thead><tr><td><strong>${tx('domaine', lang)}</strong></td><td><strong>${tx('competence', lang)}</strong></td><td><strong>${tx('description', lang)}</strong></td></tr></thead>\n`
    for (const c of l) h += `<tr><td>${escapeHtml(c.sousCategorie)}</td><td>${escapeHtml(c.nom)}</td><td>${escapeHtml(c.description)}${c.verification ? `<br><em>${tx('verification', lang)}${escapeHtml(c.verification)}</em>` : ''}</td></tr>\n`
    h += '</table>\n'
  }
  return h
}
const tfbFormations = (r: TfbRef, lang: LangDoc, no = '4'): string => {
  let h = `<h2>${no ? `${no}. ` : ''}${tx('tfbEval', lang)}</h2>\n<p>${tx('tfbEvalIntro', lang)}</p>\n`
  h += `<table><thead><tr><td><strong>${tx('code', lang)}</strong></td><td><strong>${tx('evaluation', lang)}</strong></td><td><strong>${tx('domaine', lang)}</strong></td><td><strong>${tx('description', lang)}</strong></td></tr></thead>\n`
  for (const f of r.formations) h += `<tr><td>${escapeHtml(f.code)}</td><td>${escapeHtml(f.nom)}</td><td>${escapeHtml(f.sousCategorie)}</td><td>${escapeHtml(f.description)}</td></tr>\n`
  return h + '</table>\n'
}
/* Guide des formations et compétences (v33) : le tableau de suivi et les fiches de validation suivent le
 * référentiel EN COURS (phase et niveau visé de chaque compétence, réglés dans Application mobile →
 * Compétences). Le serveur rend leur HTML (GET /formation/referentiel → guide, fmt_guide_html) ; la
 * section du modèle ne sert que si la lecture a échoué. */
type GuideFormation = Record<'fr' | 'nl', { suivi: string; fiches: string; continue?: string; quiforme?: string; catalogue?: string; competences?: string; plans?: string; evaluations?: string }>
let fmtGuide: GuideFormation | null = null
export const poserFormation = (g: GuideFormation | null) => { fmtGuide = g }
export function expandFormation(body: string, lang: LangDoc = 'fr'): string {
  if (!body.includes('data-formation')) return body
  // « continue » : les formations continues du module Formations (annexe 17 du DIP, § 4) ;
  // « quiforme » / « catalogue » / « competences » / « plans » / « evaluations » : les § 3 à 7 du Guide des formations.
  return body.replace(/<section data-formation="(suivi|fiches|continue|quiforme|catalogue|competences|plans|evaluations)">([\s\S]*?)<\/section>/g, (_m, quoi: 'suivi' | 'fiches' | 'continue' | 'quiforme' | 'catalogue' | 'competences' | 'plans' | 'evaluations', repli: string) =>
    fmtGuide?.[lang === 'nl' ? 'nl' : 'fr']?.[quoi] || repli)
}
export function expandTfbuddy(body: string, lang: LangDoc = 'fr'): string {
  if (!body.includes('data-tfbuddy')) return body
  // data-no : le numéro du titre (« 7. Évaluations… » dans le guide v32) ; absent = 4 (versions d'avant).
  return body.replace(/<section data-tfbuddy="(\w+)"(?: data-no="(\d*)")?>([\s\S]*?)<\/section>/g, (_m, quoi: string, no: string | undefined, repli: string) => {
    if (quoi === 'competences') return tfbRef ? tfbCompetences(tfbRef, lang) : repli
    if (quoi === 'formations') return tfbRef?.formations.length ? tfbFormations(tfbRef, lang, no ?? '4') : repli
    return repli
  })
}

/* ---- Camembert des documents importés ----
 * Les exports contiennent un SVG avec des boucles de gabarit
 * <sc-for list="{{ parts }}" as="p">…{{ p.d }}/{{ p.color }}…</sc-for>
 * qu'un runtime (retiré à l'import) déroulait en tranches. On les déroule ici :
 * les tranches sont calculées depuis les variables pct* du document, chaque
 * pourcentage étant apparié à sa couleur via la LÉGENDE du document
 * (pastille colorée suivie du {{ pctXxx }} correspondant). */
/* ---- Budget indicatif sur cinq ans (annexe 11 du DIP) ----
 * <section data-budget="5ans">…repli…</section> : remplacé à la génération par le compte
 * de résultat du référentiel (Implantations → Référentiel : rubriques, postes en % du CA,
 * sous-totaux « a − b ») appliqué au CA de chaque année. Client (oct. 2026) : la 5e année
 * = le CA à maturité (`ca_maturite`), chaque année précédente = la suivante ÷ (1 +
 * `croissance_ca` %), 7,5 % par défaut. Le loyer suit son % réseau (pas de bail au DIP).
 * S'arrête à l'EBITDA : ni charges financières, ni amortissements, ni impôts. Le
 * référentiel est posé par tfbuddy.ts (`chargerBudget`) ; sans lui, le repli reste. */
type BudPoste = { key: string; libelle: string; pct: number }
type BudItem = { kind: 'rubrique'; key: string; libelle: string; postes: BudPoste[] } | { kind: 'soustotal'; key: string; libelle: string; a: string; b: string }
type BudRef = { items: BudItem[]; labels?: { ebitda?: string } }
let budRef: BudRef | null = null
export const poserBudget = (r: BudRef | null) => { budRef = r && r.items?.some((i) => i.kind === 'rubrique') ? r : null }
/** Traductions NL des libellés du référentiel (rubriques, postes, sous-totaux), lues dans le cache des
 *  traductions par l'appelant (`lireTraductions`) ; un libellé sans traduction reste en français. */
let budTrad: Record<string, string> = {}
export const poserTraductionsBudget = (m: Record<string, string>) => { budTrad = m }
/** Les libellés du référentiel budget (pour demander leurs traductions). */
export const libellesBudget = (): string[] => {
  if (!budRef) return []
  const l: string[] = []
  for (const it of budRef.items) { l.push(it.libelle); if (it.kind === 'rubrique') for (const p of it.postes) l.push(p.libelle) }
  if ((budRef.labels?.ebitda ?? '').trim()) l.push((budRef.labels?.ebitda ?? '').trim())
  return [...new Set(l.filter((x) => x.trim()))]
}
/** « 450 000 », « 450.000 € », « 450000,50 » → 450000.5 ; NaN si rien ne se lit. */
export const nombreFr = (s?: string): number => {
  let t = (s ?? '').replace(/[^\d.,-]/g, '')
  if (/,\d{1,2}$/.test(t)) t = t.replace(/\./g, '').replace(',', '.')
  else t = t.replace(/[.,](?=\d{3}(\D|$))/g, '').replace(',', '.')
  return t ? parseFloat(t) : NaN
}
const locDoc = (lang: LangDoc) => (lang === 'nl' ? 'nl-BE' : 'fr-BE')
const euros = (n: number, lang: LangDoc = 'fr') => new Intl.NumberFormat(locDoc(lang), { maximumFractionDigits: 0 }).format(Math.round(n))
const pctFr = (n: number, lang: LangDoc = 'fr') => new Intl.NumberFormat(locDoc(lang), { maximumFractionDigits: 1 }).format(n) + ' %'
/** Le CA des cinq années : la 5e = maturité, chacune des précédentes = la suivante ÷ (1 + g). */
export const rampeCa = (maturite: number, croissancePct: number): number[] =>
  [4, 3, 2, 1, 0].map((k) => maturite / Math.pow(1 + croissancePct / 100, k))
function budgetHtml(r: BudRef, values: Record<string, string>, lang: LangDoc = 'fr'): string {
  const M = nombreFr(values.ca_maturite)
  const g = nombreFr(values.croissance_ca)
  if (!(M > 0) || !(g >= 0)) return `<p><strong>${tx('budVide', lang)}</strong></p>`
  const ca = rampeCa(M, g)
  const lib = (s: string) => (lang === 'nl' ? (budTrad[s] || budTrad[s.trim()] || s) : s)
  const td = (x: string, gras = false, droite = true) => `<td style="${droite ? 'text-align:right;' : ''}white-space:nowrap">${gras ? `<strong>${x}</strong>` : x}</td>`
  const ligne = (l: string, pct: string, vals: number[], gras = false, retrait = false) =>
    `<tr><td style="${retrait ? 'padding-left:4mm;' : ''}">${gras ? `<strong>${escapeHtml(l)}</strong>` : escapeHtml(l)}</td>${td(pct, gras)}${vals.map((v) => td(euros(v, lang), gras)).join('')}</tr>\n`
  let h = `<p class="dip-intro">${tx('budHyp1', lang)}${euros(M, lang)}${tx('budHyp2', lang)}${pctFr(g, lang)}${tx('budHyp3', lang)}${new Intl.NumberFormat(locDoc(lang), { maximumFractionDigits: 3 }).format(1 + g / 100)}${tx('budHyp4', lang)}</p>\n`
  h += `<table style="font-size:8.5pt"><thead><tr><td><strong>${tx('poste', lang)}</strong></td><td style="text-align:right"><strong>${tx('pctCa', lang)}</strong></td>`
    + [1, 2, 3, 4, 5].map((n) => `<td style="text-align:right"><strong>${tx('annee', lang)}${n}${n === 5 ? tx('maturite', lang) : ''}</strong></td>`).join('') + '</tr></thead>\n'
  h += ligne(tx('caHt', lang), '100 %', ca, true)
  const rubTot: Record<string, number[]> = {}
  const subTot: Record<string, number[]> = {}
  const totPct: Record<string, number> = {}
  for (const it of r.items) {
    if (it.kind === 'rubrique') {
      const p = it.postes.reduce((s, x) => s + (Number(x.pct) || 0), 0)
      rubTot[it.key] = ca.map((c) => c * p / 100); totPct[it.key] = p
      h += ligne(lib(it.libelle), pctFr(p, lang), rubTot[it.key], true)
      for (const x of it.postes) h += ligne(lib(x.libelle), pctFr(Number(x.pct) || 0, lang), ca.map((c) => c * (Number(x.pct) || 0) / 100), false, true)
    } else {
      const a = it.a === 'ca' ? ca : (subTot[it.a] ?? ca)
      const aPct = it.a === 'ca' ? 100 : (totPct[it.a] ?? 100)
      const toutes = Object.keys(rubTot)
      const b = it.b === 'all' ? ca.map((_, i) => toutes.reduce((s, k) => s + rubTot[k][i], 0)) : (rubTot[it.b] ?? ca.map(() => 0))
      const bPct = it.b === 'all' ? toutes.reduce((s, k) => s + totPct[k], 0) : (totPct[it.b] ?? 0)
      subTot[it.key] = a.map((x, i) => x - b[i]); totPct[it.key] = aPct - bPct
      h += ligne(lib(it.libelle), pctFr(aPct - bPct, lang), subTot[it.key], true)
    }
  }
  const charges = ca.map((_, i) => Object.values(rubTot).reduce((s, x) => s + x[i], 0))
  const chPct = Object.keys(rubTot).reduce((s, k) => s + totPct[k], 0)
  h += ligne(lib((r.labels?.ebitda ?? '').trim() || 'EBITDA'), pctFr(100 - chPct, lang), ca.map((c, i) => c - charges[i]), true)
  return h + '</table>\n'
}
export function expandBudget(body: string, values: Record<string, string>, lang: LangDoc = 'fr'): string {
  if (!body.includes('data-budget')) return body
  return body.replace(/<section data-budget="(\w+)">([\s\S]*?)<\/section>/g, (_m, _quoi: string, repli: string) => (budRef ? budgetHtml(budRef, values, lang) : repli))
}

/* ---- Annexe 8 : frais d'aménagement (amenagement.ts) ----
 * Le référentiel (Catalogue des postes) est posé par tfbuddy.ts (`chargerReferentiel`) ; la surface du point de
 * vente vient de la clé `__surface_pdv` (posée par Générer : dossier d'implantation, sinon emplacement), sinon de
 * `pdv_surface`. Sans référentiel, le tableau du modèle reste. */
let amenRef: ImplReseau | null = null
let amenTrad: Record<string, string> = {}
export const poserAmenagement = (r: ImplReseau | null) => { amenRef = r }
export const poserTraductionsAmenagement = (m: Record<string, string>) => { amenTrad = m }
export function expandAmenagement(body: string, values: Record<string, string>, lang: LangDoc = 'fr'): string {
  if (!body.includes('data-amenagement')) return body
  const s = nombreFr(values.__surface_pdv) || nombreFr(values.pdv_surface)
  const inv = nombreFr(values.__invest_dossier)
  return body.replace(MARQUE_AMENAGEMENT, (m) => amenagementHtml(amenRef, s > 0 ? s : null, lang === 'nl' ? 'nl' : 'fr', amenTrad, inv > 0 ? inv : null) ?? m)
}

export function expandDocCharts(body: string, values: Record<string, string>, lang: LangDoc = 'fr'): string {
  // Attribut SVG mangé par l'export (documents importés avant le correctif) : réparé au rendu.
  body = expandAmenagement(expandBudget(expandFormation(expandTfbuddy(body.replace(/sc-camel-view-box=/gi, 'viewBox='), lang), lang), values, lang), values, lang)
  if (!/<sc-for\b/i.test(body)) return body
  // Pastille en hexadécimal OU en variable CSS (ex. var(--color-primary)) —
  // la variable est résolue dans le CSS du document pour le calcul de
  // contraste, et transmise telle quelle au SVG (qui hérite du CSS).
  const cssVarHex = (expr: string): string | null => {
    const nm = /var\(\s*(--[\w-]+)\s*\)/.exec(expr)
    if (!nm) return null
    const def = new RegExp(nm[1].replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\s*:\\s*(#[0-9A-Fa-f]{3,8})').exec(body)
    return def ? def[1] : null
  }
  const legend: { color: string; hex: string; key: string }[] = []
  const legRe = /background:\s*(#[0-9A-Fa-f]{3,8}\b|var\(--[\w-]+\))[^>]*>\s*<\/span>[\s\S]{0,400}?\{\{\s*(pct[\w.-]*)\s*\}\}/g
  let m: RegExpExecArray | null
  while ((m = legRe.exec(body))) {
    if (!legend.some((l) => l.key === m![2])) {
      const color = m[1]
      legend.push({ color, hex: color.startsWith('#') ? color : (cssVarHex(color) ?? '#8D1D2C'), key: m[2] })
    }
  }
  const parts = legend
    .map((l) => ({ ...l, val: parseFloat((values[l.key] ?? '').replace(',', '.').replace(/[^\d.]/g, '')) }))
    .filter((p) => isFinite(p.val) && p.val > 0)
  const total = parts.reduce((s, p) => s + p.val, 0)
  const expand = (tpl: string): string => {
    if (!parts.length || total <= 0) return ''
    let a0 = -Math.PI / 2
    return parts.map((p) => {
      const a1 = a0 + (p.val / total) * 2 * Math.PI
      const R = 50, LR = 33
      const x1 = Math.cos(a0) * R, y1 = Math.sin(a0) * R
      const x2 = Math.cos(a1) * R, y2 = Math.sin(a1) * R
      const mid = (a0 + a1) / 2
      const hex = p.hex.length === 4 ? '#' + [...p.hex.slice(1)].map((c) => c + c).join('') : p.hex
      const [r, g, bl] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) || 0)
      const vals: Record<string, string> = {
        'p.d': `M0,0 L${x1.toFixed(2)},${y1.toFixed(2)} A${R},${R} 0 ${(a1 - a0) > Math.PI ? 1 : 0} 1 ${x2.toFixed(2)},${y2.toFixed(2)} Z`,
        'p.color': p.color,
        'p.lx': (Math.cos(mid) * LR).toFixed(2),
        'p.ly': (Math.sin(mid) * LR).toFixed(2),
        'p.txtFg': (0.299 * r + 0.587 * g + 0.114 * bl) > 150 ? '#232220' : '#FFFFFF',
        // tranche trop fine : pas de libellé dedans (la légende le donne)
        'p.tag': (p.val / total) >= 0.05 ? `${p.val} %` : '',
      }
      a0 = a1
      return tpl.replace(/\{\{\s*(p\.[\w-]+)\s*\}\}/g, (_m0, k: string) => vals[k] ?? '')
    }).join('')
  }
  return body.replace(/<sc-for\b[^>]*>([\s\S]*?)<\/sc-for\s*>/gi, (_m0, tpl: string) => expand(tpl))
}

/** Assainit le HTML d'un modèle avant rendu : retire <script> et attributs on*.
 *  (Les aperçus passent en plus par des iframes sandbox.) */
export const sanitizeDocHtml = (html: string): string =>
  html
    .replace(/<script\b[\s\S]*?<\/script\s*>/gi, '')
    .replace(/<script\b[^>]*\/?>/gi, '')
    .replace(/\son[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, '')

export const slugify = (s: string): string =>
  s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')

/** Nom de fichier normalisé d'un document généré : {code}_{candidat}_{date}.pdf */
export const docFileName = (tpl: { code?: string; name: string }, candName: string): string =>
  `${tpl.code || slugify(tpl.name) || 'document'}_${slugify(candName) || 'candidat'}_${new Date().toISOString().slice(0, 10)}.pdf`

/**
 * Aperçu d'un e-mail dans un cadre plus étroit que 600 px (téléphone) : le
 * gabarit de 600 px se resserre à la largeur du cadre au lieu d'être coupé à
 * droite. Pour l'APERÇU seulement — l'e-mail envoyé ne change pas. Au-delà de
 * 600 px, `max-width: 600px` du gabarit garde la même largeur qu'avant.
 */
export const apercuEtroit = (html: string): string => {
  const st = '<style>table[width="600"]{width:100%!important}img{max-width:100%;height:auto}</style>'
  return /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, (m) => m + st) : st + html
}
