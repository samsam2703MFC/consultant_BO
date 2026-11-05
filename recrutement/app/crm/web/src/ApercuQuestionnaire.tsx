import { useEffect, useState } from 'react'
import { listForms, type CrmForm, type FormField } from './api'
import { lireTraductions, traduireLot, type Lang } from './langue'

/**
 * Le questionnaire tel que le candidat le lira, dans SA langue — à droite de
 * l'aperçu de l'envoi groupé du 1er e-mail (client, oct. 2026 : « rajouter un
 * visualiseur de questionnaire, dans la bonne langue »).
 *
 * Même source que la page publique `#q=` : le formulaire ENREGISTRÉ, chaque
 * texte (question, aide, choix, intro) lu dans le cache de traduction par sa
 * clé française — celle de `tx_lot` / `tx` côté espace candidat. Rien n'est
 * traduit à l'ouverture : un texte encore sans traduction est montré en
 * français, SURLIGNÉ, avec « ✨ Traduire les N » (le même lot que Paramètres →
 * Formulaires → 🌐 Traductions). Les textes FIXES de la page (salutation,
 * « Section 2 sur 9 », Oui / Non, bouton d'envoi) sont ceux de l'espace
 * candidat (`app/web/src/lib/i18n.ts`), recopiés ici : relus, jamais d'IA.
 */
const RUBY = '#8D1D2C'
const MUT = '#86868B'
const INK = '#1D1D1F'
const NOM_LANGUE: Record<Lang, string> = { fr: 'français', nl: 'néerlandais', en: 'anglais' }

const L = {
  fr: {
    hello: 'Bonjour', send: 'Envoyer mes réponses',
    introDefault: "Quelques questions pour préparer notre échange. Vos réponses nous permettent de vous proposer l'emplacement et l'accompagnement qui vous correspondent.",
    privacy: "Vos réponses ne sont visibles que par l'équipe L'Atelier By.", personal: 'Ce lien vous est personnel — ne le transférez pas.',
    yes: 'Oui', no: 'Non', from: 'De', to: 'à', day: 'Jour', month: 'Mois', year: 'Année', hour: 'Heure', asap: 'Dès que possible',
    quarter: (n: number, y: number) => `${['1er', '2e', '3e', '4e'][n - 1]} Trimestre ${y}`,
    expIntro: 'Vos 3 dernières expériences professionnelles, de la plus récente à la plus ancienne.',
    expRole: 'Poste occupé — ex. Responsable de magasin',
    sectionOf: (n: number, t: number) => `Section ${n} sur ${t}`,
    draftKept: '💾 Vos réponses sont gardées sur cet appareil : vous pouvez fermer la page et revenir plus tard.',
    dispoFirst: 'Cliquez un jour dans le calendrier.', dispoFoot: (m: number) => `Jusqu’à ${m} jours · dimanches et jours passés éteints`,
    photoPick: '📷 Prendre ou choisir une photo',
  },
  nl: {
    hello: 'Hallo', send: 'Mijn antwoorden versturen',
    introDefault: 'Een paar vragen om ons gesprek voor te bereiden. Uw antwoorden helpen ons de locatie en de begeleiding voor te stellen die bij u passen.',
    privacy: "Uw antwoorden zijn alleen zichtbaar voor het team van L'Atelier By.", personal: 'Deze link is persoonlijk — stuur hem niet door.',
    yes: 'Ja', no: 'Nee', from: 'Van', to: 'tot', day: 'Dag', month: 'Maand', year: 'Jaar', hour: 'Uur', asap: 'Zo snel mogelijk',
    quarter: (n: number, y: number) => `${n}e kwartaal ${y}`,
    expIntro: 'Uw 3 laatste werkervaringen, van de meest recente naar de oudste.',
    expRole: 'Functie — bv. Winkelverantwoordelijke',
    sectionOf: (n: number, t: number) => `Deel ${n} van ${t}`,
    draftKept: '💾 Uw antwoorden worden op dit toestel bewaard: u kunt de pagina sluiten en later terugkomen.',
    dispoFirst: 'Klik op een dag in de kalender.', dispoFoot: (m: number) => `Tot ${m} dagen · zondagen en voorbije dagen niet beschikbaar`,
    photoPick: '📷 Een foto nemen of kiezen',
  },
  en: {
    hello: 'Hello', send: 'Send my answers',
    introDefault: 'A few questions to prepare our conversation. Your answers help us suggest the location and support that suit you.',
    privacy: "Your answers are only visible to the L'Atelier By team.", personal: 'This link is personal — please do not forward it.',
    yes: 'Yes', no: 'No', from: 'From', to: 'to', day: 'Day', month: 'Month', year: 'Year', hour: 'Time', asap: 'As soon as possible',
    quarter: (n: number, y: number) => `Q${n} ${y}`,
    expIntro: 'Your 3 most recent work experiences, from the most recent to the oldest.',
    expRole: 'Position held — e.g. Store manager',
    sectionOf: (n: number, t: number) => `Section ${n} of ${t}`,
    draftKept: '💾 Your answers are kept on this device: you can close the page and come back later.',
    dispoFirst: 'Click a day in the calendar.', dispoFoot: (m: number) => `Up to ${m} days · Sundays and past days unavailable`,
    photoPick: '📷 Take or choose a photo',
  },
}

// Les formulaires changent rarement : une lecture pour toute la fenêtre.
let formsP: Promise<CrmForm[]> | null = null
const textesDe = (f: CrmForm) => [f.name, f.intro, ...f.fields.flatMap((x) => [x.label, x.help, ...x.options])].filter((t) => t.trim() !== '')

export default function ApercuQuestionnaire({ formId, lang, prenom }: { formId: number; lang: Lang; prenom: string }) {
  const [form, setForm] = useState<CrmForm | null | 'absent'>(null)
  const [trad, setTrad] = useState<Map<string, string> | null>(null)
  const [tour, setTour] = useState(0)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')

  useEffect(() => {
    let vivant = true
    setForm(null)
    if (!formsP) formsP = listForms(true)
    formsP.then((l) => { if (vivant) setForm(l.find((f) => f.id === formId) ?? 'absent') })
    return () => { vivant = false }
  }, [formId])

  useEffect(() => {
    if (!form || form === 'absent') return
    let vivant = true
    setTrad(null)
    if (lang === 'fr') { setTrad(new Map()); return }
    lireTraductions(textesDe(form), lang).then((lignes) => {
      if (!vivant) return
      setTrad(new Map(lignes.filter((l) => l.txt.trim()).map((l) => [l.fr, l.txt])))
    })
    return () => { vivant = false }
  }, [form, lang, tour])

  if (form === 'absent') return <div style={{ fontSize: '12.5px', color: '#9B2C2C', padding: '12px 0' }}>Le questionnaire n° {formId} est introuvable (supprimé ?) : le lien de l'e-mail mènerait à une page vide.</div>
  if (!form || !trad) return <div style={{ fontSize: '12.5px', color: MUT, padding: '12px 0' }}>Lecture du questionnaire…</div>

  const T = L[lang]
  const manquants = lang === 'fr' ? [] : [...new Set(textesDe(form))].filter((t) => !trad.has(t))
  // Un texte de la base dans la langue du candidat ; surligné s'il resterait en français.
  const tx = (t: string) => {
    if (!t.trim() || lang === 'fr') return <>{t}</>
    const v = trad.get(t)
    return v ? <>{v}</> : <mark title="Pas encore traduit : en français pour l'instant" style={{ background: '#FBE7C2', color: 'inherit', borderRadius: 3, padding: '0 2px' }}>{t}</mark>
  }
  const traduireManquants = async () => {
    setBusy(true); setMsg('')
    const r = await traduireLot(manquants, lang, undefined, 'questionnaire')
    setBusy(false)
    if (!r.ok) setMsg("La traduction automatique n'a pas abouti (IA non configurée ou sans crédit). Écrivez-les dans Paramètres → Recrutement → Questionnaires → le questionnaire → 🌐 Traductions.")
    setTour((n) => n + 1)
  }

  const sections = form.fields.filter((f) => f.ftype === 'section').length
  let sec = 0
  const pill = (txt: React.ReactNode, k?: string | number) => <span key={k} style={{ display: 'inline-block', border: '1px solid rgba(60,60,67,.16)', background: '#fff', borderRadius: 6, padding: '6px 12px', fontSize: '12px', color: INK }}>{txt}</span>
  const boite = (h = 34, txt?: React.ReactNode) => <div style={{ height: h, border: '1px solid rgba(60,60,67,.16)', background: '#fff', borderRadius: 9, boxSizing: 'border-box', padding: '8px 11px', fontSize: '12px', color: '#AEAEB2' }}>{txt}</div>
  const champ = (f: FormField) => {
    switch (f.ftype) {
      case 'textarea': return boite(70)
      case 'bool': return <div style={{ display: 'flex', gap: 6 }}>{pill(T.yes)}{pill(T.no)}</div>
      case 'choice': return <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>{f.options.map((o, i) => pill(tx(o), i))}</div>
      case 'multi': return <div style={{ display: 'flex', flexDirection: 'column', gap: 5 }}>{f.options.map((o, i) => (
        <span key={i} style={{ display: 'flex', alignItems: 'center', gap: 8, border: '1px solid rgba(60,60,67,.16)', background: '#fff', borderRadius: 9, padding: '7px 11px', fontSize: '12px' }}>
          <span style={{ width: 13, height: 13, border: '1.5px solid #AEAEB2', borderRadius: 3, flex: '0 0 auto' }} />{tx(o)}
        </span>))}</div>
      case 'date': return <div style={{ display: 'flex', gap: 6 }}>{[T.day, T.month, T.year].map((x) => <span key={x} style={{ flex: '0 0 auto' }}>{boite(32, x + ' ▾')}</span>)}</div>
      case 'datetime': return <div style={{ display: 'flex', gap: 6 }}>{[T.day, T.hour].map((x) => <span key={x} style={{ flex: '0 0 auto' }}>{boite(32, '📅 ' + x)}</span>)}</div>
      case 'periode': return <div style={{ display: 'flex', alignItems: 'center', gap: 6, fontSize: '12px' }}>{T.from}<span style={{ flex: 1 }}>{boite(32)}</span>{T.to}<span style={{ flex: 1 }}>{boite(32)}</span></div>
      case 'trimestre': {
        const d = new Date(); let q = Math.floor(d.getMonth() / 3) + 1, y = d.getFullYear()
        const l: string[] = [T.asap]
        for (let i = 0; i < 6; i++) { l.push(T.quarter(q, y)); q++; if (q > 4) { q = 1; y++ } }
        return <div style={{ display: 'flex', flexDirection: 'column', gap: 5 }}>{l.map((x) => <span key={x} style={{ border: '1px solid rgba(60,60,67,.16)', background: '#fff', borderRadius: 9, padding: '6px 11px', fontSize: '12px' }}>{x}</span>)}</div>
      }
      case 'experience': return <><div style={{ fontSize: '11.5px', color: MUT, marginBottom: 6 }}>{T.expIntro}</div>{boite(32, T.expRole)}</>
      case 'dispo': return (
        <div style={{ border: '1px solid rgba(60,60,67,.12)', borderRadius: 10, background: '#fff', padding: '9px 11px' }}>
          <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 7 }}>📅 {T.dispoFirst}</div>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>{f.options.map((o, i) => pill(tx(o), i))}</div>
          <div style={{ fontSize: '10.5px', color: MUT, marginTop: 7 }}>{T.dispoFoot(3)}</div>
        </div>
      )
      case 'photo': return <span style={{ display: 'inline-block', border: '1px solid ' + RUBY, color: RUBY, background: '#fff', borderRadius: 9, padding: '7px 12px', fontSize: '12px', fontWeight: 600 }}>{T.photoPick}</span>
      case 'rendezvous': return boite(34, '📅 …')
      default: return boite(34)
    }
  }

  return (
    <div>
      <div style={{ fontSize: '11.5px', color: MUT, marginBottom: 6, lineHeight: 1.5 }}>
        Questionnaire <b style={{ color: '#5A5A5F' }}>« {form.name} »</b> — en <b style={{ color: '#5A5A5F' }}>{NOM_LANGUE[lang]}</b>
        {lang !== 'fr' && (manquants.length === 0
          ? <span style={{ color: '#1A6629', fontWeight: 600 }}> · ✓ tout est traduit</span>
          : <span style={{ color: '#8A5A12', fontWeight: 600 }}> · {manquants.length} texte{manquants.length > 1 ? 's' : ''} encore en français (surligné{manquants.length > 1 ? 's' : ''})</span>)}
      </div>
      {lang !== 'fr' && manquants.length > 0 && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 8 }}>
          <button type="button" onClick={() => void traduireManquants()} disabled={busy}
            style={{ border: '1px solid rgba(46,94,140,.35)', background: '#fff', color: '#2E5E8C', borderRadius: 6, padding: '4px 12px', fontSize: '11.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit' }}>
            {busy ? 'Traduction…' : manquants.length > 1 ? `✨ Traduire les ${manquants.length}` : '✨ Le traduire'}
          </button>
          {msg && <span style={{ fontSize: '11.5px', color: '#9B2C2C', lineHeight: 1.4 }}>{msg}</span>}
        </div>
      )}
      {/* La page publique, en réduction : bandeau, salutation, questions, bouton. */}
      <div style={{ border: '1px solid rgba(60,60,67,.12)', borderRadius: 12, overflow: 'hidden', background: '#FFFFFF' }}>
        <div style={{ background: INK, padding: '12px 16px', display: 'flex', alignItems: 'center', gap: 10 }}>
          <span style={{ color: '#fff', fontSize: '12px', letterSpacing: '.3em', fontWeight: 600 }}>L'ATELIER</span>
          <span style={{ marginLeft: 'auto', fontSize: '10px', fontWeight: 600, color: INK, background: '#fff', borderRadius: 4, padding: '1px 6px' }}>{lang.toUpperCase()}</span>
        </div>
        <div style={{ padding: '14px 16px 16px', maxHeight: '50vh', overflowY: 'auto' }}>
          <div style={{ fontSize: '16px', marginBottom: 4 }}>{T.hello}{prenom ? ` ${prenom}` : ''} 👋</div>
          <div style={{ fontSize: '12px', color: MUT, lineHeight: 1.55, marginBottom: 12, whiteSpace: 'pre-line' }}>{form.intro.trim() ? tx(form.intro) : T.introDefault}</div>
          {form.fields.length > 8 && <div style={{ background: '#E6F0E4', color: '#1A6629', borderRadius: 8, padding: '6px 10px', fontSize: '11px', fontWeight: 600, lineHeight: 1.45, marginBottom: 12 }}>{T.draftKept}</div>}
          {form.fields.map((f, i) => {
            if (f.ftype === 'section') {
              sec++
              return (
                <div key={i} style={{ margin: i ? '20px 0 10px' : '0 0 10px', paddingTop: i ? 10 : 0, borderTop: i ? '2px solid rgba(141,29,44,.18)' : 'none' }}>
                  {sections > 1 && <div style={{ fontSize: '9.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{T.sectionOf(sec, sections)}</div>}
                  <div style={{ fontSize: '14px', fontWeight: 600, color: RUBY, lineHeight: 1.3 }}>{tx(f.label)}</div>
                  {f.help.trim() && <div style={{ fontSize: '11px', color: MUT, background: '#F1EEE8', borderRadius: 8, padding: '6px 9px', marginTop: 6, lineHeight: 1.45 }}>{tx(f.help)}</div>}
                </div>
              )
            }
            return (
              <div key={i} style={{ marginBottom: 13 }}>
                <div style={{ fontSize: '12.5px', fontWeight: 600, marginBottom: 2 }}>{tx(f.label)}{f.required && <span style={{ color: RUBY }}> *</span>}</div>
                {f.help.trim() && <div style={{ fontSize: '11px', color: MUT, marginBottom: 6, lineHeight: 1.45 }}>{tx(f.help)}</div>}
                {champ(f)}
              </div>
            )
          })}
          <div style={{ background: RUBY, color: '#fff', borderRadius: 6, padding: 10, textAlign: 'center', fontSize: '12.5px', fontWeight: 600, marginTop: 6 }}>{T.send}</div>
          <div style={{ fontSize: '10.5px', color: '#AEAEB2', textAlign: 'center', marginTop: 8, lineHeight: 1.5 }}>{T.privacy}<br />{T.personal}</div>
        </div>
      </div>
    </div>
  )
}
