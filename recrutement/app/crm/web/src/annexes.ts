import { useEffect, useState } from 'react'
import type { ImplFile } from './api'

/* Annexes du dossier d'implantation — les PDF joints (devis, factures, bail)
 * rendus page à page en images, pour que la boîte d'impression du navigateur
 * sorte UN SEUL fichier : le dossier puis toutes ses pièces.
 *
 * Pourquoi des images et pas une fusion de PDF ? Le navigateur ne sait pas
 * imprimer un PDF embarqué dans une page HTML (l'<iframe> sort blanche ou
 * tronquée selon le moteur), et fusionner côté serveur exigerait une librairie
 * PDF entière pour un geste qui arrive quelques fois par dossier. On rasterise
 * donc chaque page à ~150 dpi via pdf.js — le texte du devis n'est plus
 * sélectionnable dans le PDF final, mais il est lisible, et le dossier
 * lui-même (pages 1-7) reste du vrai texte. pdf.js n'est chargé qu'à
 * l'ouverture du dossier, et seulement s'il y a des pièces. */

export type AnnexePage = { fileId: number; annexe: number; page: number; nbPages: number; src: string; paysage: boolean }
export type AnnexeEtat = { fileId: number; nbPages: number; erreur?: string }

/** Largeur cible en pixels d'une page rendue : 178 mm (zone utile A4) à 150 dpi. */
const LARGEUR_PX = 1051

export function useAnnexes(files: ImplFile[]): { pages: AnnexePage[]; etats: AnnexeEtat[]; pret: boolean; rendues: number; total: number | null } {
  const [pages, setPages] = useState<AnnexePage[]>([])
  const [etats, setEtats] = useState<AnnexeEtat[]>([])
  const [rendues, setRendues] = useState(0)
  const [total, setTotal] = useState<number | null>(null)
  const [pret, setPret] = useState(files.length === 0)
  const cle = files.map((f) => f.id).join(',')

  useEffect(() => {
    /* Un drapeau PAR exécution de l'effet : quand la liste change en cours de
       route (pièce ajoutée), l'ancien rendu doit s'arrêter, pas se partager un
       drapeau avec le nouveau — sinon ses pages viendraient s'intercaler. */
    const vivant = { current: true }
    setPages([]); setEtats([]); setRendues(0); setTotal(null); setPret(files.length === 0)
    if (files.length === 0) return
    void (async () => {
      let pdfjs: typeof import('pdfjs-dist')
      try {
        pdfjs = await import('pdfjs-dist')
        const worker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default
        pdfjs.GlobalWorkerOptions.workerSrc = worker
      } catch {
        if (vivant.current) { setEtats(files.map((f) => ({ fileId: f.id, nbPages: 0, erreur: 'moteur PDF indisponible' }))); setPret(true) }
        return
      }
      // 1 · ouvrir tout, pour connaître le nombre total de pages (et l'afficher).
      const docs: { f: ImplFile; doc: import('pdfjs-dist').PDFDocumentProxy | null; erreur?: string }[] = []
      for (const f of files) {
        try {
          const doc = await pdfjs.getDocument({ url: f.url, withCredentials: true }).promise
          docs.push({ f, doc })
        } catch (e) {
          docs.push({ f, doc: null, erreur: e instanceof Error && /password/i.test(e.message) ? 'PDF protégé par mot de passe' : 'fichier illisible' })
        }
      }
      if (!vivant.current) return
      setEtats(docs.map((x) => ({ fileId: x.f.id, nbPages: x.doc?.numPages ?? 0, erreur: x.erreur })))
      setTotal(docs.reduce((s, x) => s + (x.doc?.numPages ?? 0), 0))
      // 2 · rendre page à page, en publiant au fur et à mesure : l'aperçu se
      //     remplit sous les yeux, et un gros devis ne bloque pas les petits.
      const canvas = document.createElement('canvas')
      const ctx = canvas.getContext('2d', { alpha: false })
      let n = 0
      for (const [i, { f, doc }] of docs.entries()) {
        const annexe = i + 1   // constante par pièce : les mises à jour d'état sont différées
        if (!doc || !ctx) continue
        for (let p = 1; p <= doc.numPages; p++) {
          if (!vivant.current) { void doc.destroy(); return }
          try {
            const page = await doc.getPage(p)
            const base = page.getViewport({ scale: 1 })
            const paysage = base.width > base.height
            // Une page paysage se couche sur la largeur utile ; une portrait aussi —
            // c'est la hauteur qui la limite alors (265 mm), object-fit fait le reste.
            const scale = LARGEUR_PX / base.width
            const vp = page.getViewport({ scale })
            canvas.width = Math.round(vp.width); canvas.height = Math.round(vp.height)
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height)
            await page.render({ canvasContext: ctx, viewport: vp }).promise
            const src = canvas.toDataURL('image/jpeg', 0.88)
            page.cleanup()
            if (!vivant.current) return
            setPages((prev) => [...prev, { fileId: f.id, annexe, page: p, nbPages: doc.numPages, src, paysage }])
          } catch {
            setPages((prev) => [...prev, { fileId: f.id, annexe, page: p, nbPages: doc.numPages, src: '', paysage: false }])
          }
          n++
          setRendues(n)
        }
        void doc.destroy()
      }
      if (vivant.current) setPret(true)
    })()
    return () => { vivant.current = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cle])

  return { pages, etats, pret, rendues, total }
}
