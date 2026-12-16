// Haut de page et comparaison des deux formules : franchise (avec apport) et
// location-gérance (parcours tremplin, sans apport). Maquette validée par Sam
// le 16/12/2026 (design system de la landing, ds.css).
//
// Montants montrés au candidat : l'apport, le salaire et la part du bénéfice
// SEULEMENT (règle de Sam pour les documents du tremplin) — jamais ce qu'il
// verse au réseau, ni l'épargne, ni le rachat.
import { useState } from 'react'
import type { Lang } from './i18n'

export type Formule = 'franchise' | 'location' | 'indecis'
type L_ = (key: string, fr: string) => string

const Fl = () => <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
const Cle = () => <svg viewBox="0 0 24 24"><circle cx="8" cy="15" r="4" /><path d="M11 12l9-9M17 6l3 3M15 8l2 2" /></svg>
const Pousse = () => <svg viewBox="0 0 24 24"><path d="M12 21v-9" /><path d="M12 12c0-4 3-7 8-7 0 4-3 7-8 7z" /><path d="M12 14c0-3-2-5-6-5 0 3 2 5 6 5z" /></svg>
const Ok = () => <svg viewBox="0 0 24 24"><path d="M5 12l5 5 9-10" /></svg>

/** 15000 → « 15.000 € » (fr, nl) · « €15,000 » (en). */
export function euros(n: number, lang: Lang): string {
  const s = String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, lang === 'en' ? ',' : '.')
  return lang === 'en' ? `€${s}` : `${s} €`
}

/** Héros + onglets Franchise / Location-gérance. */
export function Formules({ lang, L, onDossier, onComparer }: { lang: Lang; L: L_; onDossier: (f: Formule) => void; onComparer: () => void }) {
  const [onglet, setOnglet] = useState<'franchise' | 'location'>('franchise')
  const salaire = euros(5000, lang)
  const onglets = [
    { id: 'franchise' as const, ic: <Cle />, t1: L('fo.tab1', 'Franchise'), t2: L('fo.tab1.sub', "Vous avez un apport : le magasin est à vous dès l'ouverture."), badge: L('fo.tab1.badge', 'Dès {m}').replace('{m}', euros(15000, lang)) },
    { id: 'location' as const, ic: <Pousse />, t1: L('fo.tab2', 'Location-gérance'), t2: L('fo.tab2.sub', "Sans apport : vous l'exploitez 3 ans, puis il devient le vôtre."), badge: L('fo.tab2.badge', "{m} d'apport").replace('{m}', euros(0, lang)) },
  ]
  // Flèches gauche / droite entre les onglets (rôle tablist).
  const clavier = (e: React.KeyboardEvent) => {
    if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return
    e.preventDefault()
    const autre = onglet === 'franchise' ? 'location' : 'franchise'
    setOnglet(autre)
    document.getElementById(`fo-tab-${autre}`)?.focus()
  }
  const fr = onglet === 'franchise'
  const etapes = fr
    ? [
      [L('fo.f.s1q', 'Avant'), L('fo.f.s1w', 'Le projet et le financement'), L('fo.f.s1d', "Étude de l'emplacement, plan financier, accompagnement auprès de la banque.")],
      [L('fo.f.s2q', 'Six semaines'), L('fo.f.s2w', 'La formation'), L('fo.f.s2d', "Le métier et la gestion. Aucune expérience en boulangerie n'est requise.")],
      [L('fo.f.s3q', "Dès l'ouverture"), L('fo.f.s3w', 'Votre boulangerie'), L('fo.f.s3d', 'Un garant sur place pour le lancement, puis un suivi permanent.')],
    ]
    : [
      [L('fo.l.s1q', 'Avant'), L('fo.l.s1w', 'Le réseau finance'), L('fo.l.s1d', "Le magasin, les travaux, le matériel et le droit d'entrée. Vous n'apportez rien.")],
      [L('fo.l.s2q', 'Années 1 à 3'), L('fo.l.s2w', 'Vous exploitez et vous épargnez'), L('fo.l.s2d', 'En location-gérance. Chaque semaine, vous mettez de côté sur un compte bloqué à votre nom.')],
      [L('fo.l.s3q', "Dès l'année 4"), L('fo.l.s3w', 'Le magasin devient le vôtre'), L('fo.l.s3d', 'Vous le rachetez, sans intérêt. Votre épargne vous revient ensuite.')],
    ]
  const figs = fr
    ? [
      [L('fo.fig.apport', 'Apport'), L('fo.f.apport', 'Dès {m}').replace('{m}', euros(15000, lang)), L('fo.f.apport.s', 'Avec notre système de prêt subordonné*.'), false],
      [L('fo.fig.magasin', 'Le magasin'), L('fo.fig.avous', 'À vous'), L('fo.f.magasin.s', "Dès l'ouverture."), false],
      [L('fo.fig.salaire', 'Votre salaire'), L('fo.fig.salaire.v', '{m} brut').replace('{m}', salaire), L('fo.f.salaire.s', 'Au minimum, chaque mois.'), false],
      [L('fo.fig.benef', 'En plus, le bénéfice'), L('fo.fig.benef.v', '8 à 12 %'), L('fo.fig.benef.s', "de votre chiffre d'affaires, en général."), true],
    ] as const
    : [
      [L('fo.fig.apport', 'Apport'), euros(0, lang), L('fo.l.apport.s', 'Le réseau avance tout.'), false],
      [L('fo.fig.magasin', 'Le magasin'), L('fo.fig.avous', 'À vous'), L('fo.l.magasin.s', 'Après trois ans.'), false],
      [L('fo.fig.salaire', 'Votre salaire'), L('fo.fig.salaire.v', '{m} brut').replace('{m}', salaire), L('fo.l.salaire.s', 'Au minimum, dès le premier mois.'), false],
      [L('fo.fig.benef', 'En plus, le bénéfice'), L('fo.fig.benef.v', '8 à 12 %'), L('fo.fig.benef.s', "de votre chiffre d'affaires, en général."), true],
    ] as const

  return (
    <>
      <div className="fo-hero">
        <div className="la-rev in">
          <div className="fo-kick">{L('fo.kick', 'Franchise · Belgique')}</div>
          <h1 className="fo-h1">{L('fo.h1a', 'Ouvrez votre')} <em>{L('fo.h1b', 'boulangerie.')}</em></h1>
          <p className="fo-script">{L('fo.script', 'Avec un apport, ou sans.')}</p>
          <p className="fo-lead">{L('fo.lead', "Deux formules pour rejoindre L'Atelier By. Le même concept, la même formation, le même accompagnement : seule la façon de démarrer change.")}</p>
        </div>
        <div className="fo-visu la-rev in" aria-hidden><img src="img/brioche.png" alt="" /></div>
      </div>

      <div className="fo-wrap" id="formules">
        <div className="fo-tabs" role="tablist" aria-label={L('fo.tabs.aria', 'Les deux formules')} onKeyDown={clavier}>
          {onglets.map((o) => (
            <button key={o.id} id={`fo-tab-${o.id}`} type="button" role="tab" className="fo-tab"
              aria-selected={onglet === o.id} aria-controls="fo-panel" tabIndex={onglet === o.id ? 0 : -1}
              onClick={() => setOnglet(o.id)}>
              <span className="ic">{o.ic}</span>
              <span><span className="t1">{o.t1}</span><span className="t2">{o.t2}</span></span>
              <span className="badge">{o.badge}</span>
            </button>
          ))}
        </div>

        <div id="fo-panel" key={onglet} className="fo-panel" role="tabpanel" aria-labelledby={`fo-tab-${onglet}`}>
          <div>
            <div className="fo-kick">{fr ? L('fo.f.kick', 'La franchise') : L('fo.l.kick', 'Le parcours tremplin')}</div>
            <h2>{fr ? L('fo.f.h2', 'Propriétaire dès le premier jour.') : L('fo.l.h2', 'Sans apport, et pourtant chez vous.')}</h2>
            <p className="intro">{fr
              ? L('fo.f.p', "Vous créez votre société, vous apportez une partie du financement et la banque fait le reste. Nous trouvons l'emplacement, nous vous formons et nous restons à vos côtés après l'ouverture.")
              : L('fo.l.p', 'Le réseau trouve et finance votre magasin. Vous l’exploitez avec votre propre société, vous bâtissez votre apport, puis vous le rachetez.')}</p>
            <div className="fo-steps">
              {etapes.map(([q, w, d], i) => (
                <div key={i} className="fo-st">
                  <span className="n">{i + 1}</span>
                  <div><div className="fo-kick">{q}</div><div className="w">{w}</div><div className="d">{d}</div></div>
                </div>
              ))}
            </div>
          </div>
          <div className="fo-figs">
            {figs.map(([k, v, s, accent], i) => (
              <div key={i} className="fo-fig"><span className="fo-kick">{k}</span><span className={accent ? 'v p' : 'v'}>{v}</span><span className="s">{s}</span></div>
            ))}
            <div className="fo-cta">
              <div className="row">
                <button type="button" className="fo-btn" onClick={() => onDossier(onglet)}>
                  {fr ? L('fo.f.cta', 'Recevoir le dossier franchise') : L('fo.l.cta', 'Recevoir le dossier tremplin')}<Fl />
                </button>
                <button type="button" className="fo-btn sec" onClick={onComparer}>{L('fo.comparer', 'Comparer')}</button>
              </div>
              <span className="fo-note">{fr ? L('fo.f.note', '* sous conditions, selon votre dossier.') : L('fo.l.note', 'Les contrats et le DIP font foi.')}</span>
            </div>
          </div>
        </div>
      </div>
    </>
  )
}

/** Le choix de formule, partagé par la comparaison et le formulaire. */
export function ChoixFormule({ L, valeur, onChange, nom }: { L: L_; valeur: Formule | ''; onChange: (f: Formule) => void; nom?: string }) {
  const opts: [Formule, string][] = [
    ['franchise', L('fo.tab1', 'Franchise')],
    ['location', L('fo.tab2', 'Location-gérance')],
    ['indecis', L('fo.indecis', 'Je ne sais pas encore')],
  ]
  return (
    <div className="fo-choix" role="radiogroup" aria-label={L('fo.form.label', 'Formule souhaitée')}>
      {opts.map(([v, t]) => (
        <label key={v} className={valeur === v ? 'fo-opt on' : 'fo-opt'}>
          <input type="radio" name={nom || 'fo-choix'} value={v} checked={valeur === v} onChange={() => onChange(v)} />
          <span className="r" aria-hidden />{t}
        </label>
      ))}
    </div>
  )
}

/** Les deux formules côte à côte, puis le choix et le bouton du dossier. */
export function Comparaison({ lang, L, formule, onFormule, onDossier }: { lang: Lang; L: L_; formule: Formule | ''; onFormule: (f: Formule) => void; onDossier: () => void }) {
  const lignes: [string, string, string][] = [
    [L('fo.c.apport', 'Apport au départ'),
      L('fo.c.apport.f', '<b>Dès {m}</b> avec notre système de prêt subordonné').replace('{m}', euros(15000, lang)),
      L('fo.c.apport.l', '<b>{m}</b> : le réseau avance tout').replace('{m}', euros(0, lang))],
    [L('fo.c.avous', 'Le magasin est à vous'), L('fo.c.avous.f', "Dès l'ouverture"), L('fo.c.avous.l', 'Après trois ans de location-gérance')],
    [L('fo.c.finance', 'Qui finance le magasin'), L('fo.c.finance.f', 'Vous, avec la banque'), L('fo.c.finance.l', 'Le réseau, puis vous le rachetez sans intérêt')],
    [L('fo.c.construit', 'Votre apport se construit'), L('fo.c.construit.f', 'Avant de démarrer'), L('fo.c.construit.l', 'En épargnant chaque semaine pendant trois ans')],
  ]
  const communes: [string, string, boolean][] = [
    [L('fo.c.salaire', 'Votre salaire'), L('fo.c.salaire.v', '<b>{m} brut</b> au minimum par mois, dès le premier mois, dans les deux formules').replace('{m}', euros(5000, lang)), false],
    [L('fo.c.benef', 'Le bénéfice'), L('fo.c.benef.v', "Il vous revient : en général <b>8 à 12 %</b> de votre chiffre d'affaires"), false],
    [L('fo.c.suivi', 'Formation et suivi'), L('fo.c.suivi.v', 'Six semaines de formation, garant au lancement, suivi permanent : les mêmes'), true],
  ]
  // Textes à nous (dictionnaires relus), jamais saisis par un visiteur : le
  // seul balisage permis est <b>.
  const html = (s: string) => ({ __html: s.replace(/<(?!\/?b>)/g, '&lt;') })
  return (
    <div className="fo-cmp">
      <div className="la-rev">
        <div className="fo-kick">{L('fo.c.kick', 'Comparer')}</div>
        <h2>{L('fo.c.h2', 'Deux façons de démarrer.')}</h2>
        <p className="fo-lead">{L('fo.c.lead', 'Le métier, la formation et l’accompagnement sont les mêmes. Ce qui change : votre apport, et le moment où le magasin devient le vôtre.')}</p>
      </div>
      <div className="fo-tbl la-rev" role="table" aria-label={L('fo.c.h2', 'Deux façons de démarrer.')}>
        <div className="fo-row hd" role="row">
          <div className="k" role="columnheader" />
          <div className="c" role="columnheader"><span className="fo-kick">{L('fo.c.avec', 'Avec apport')}</span><span className="t1">{L('fo.tab1', 'Franchise')}</span></div>
          <div className="c alt" role="columnheader"><span className="fo-kick">{L('fo.c.sans', 'Sans apport')}</span><span className="t1">{L('fo.tab2', 'Location-gérance')}</span></div>
        </div>
        {lignes.map(([k, a, b]) => (
          <div key={k} className="fo-row" role="row">
            <div className="k" role="rowheader">{k}</div>
            <div className="c" role="cell" dangerouslySetInnerHTML={html(a)} />
            <div className="c alt" role="cell" dangerouslySetInnerHTML={html(b)} />
          </div>
        ))}
        {communes.map(([k, v, chk]) => (
          <div key={k} className="fo-row" role="row">
            <div className="k" role="rowheader">{k}</div>
            <div className="c same" role="cell">{chk && <span className="fo-chk"><Ok /></span>}<span dangerouslySetInnerHTML={html(v)} /></div>
          </div>
        ))}
        <div className="fo-row" role="row">
          <div className="k" role="rowheader">{L('fo.c.qui', 'Pour qui')}</div>
          <div className="c" role="cell">{L('fo.c.qui.f', 'Vous avez déjà une épargne et voulez être chez vous tout de suite')}</div>
          <div className="c alt" role="cell">{L('fo.c.qui.l', "Vous voulez entreprendre, mais vous n'avez pas encore d'apport")}</div>
        </div>
      </div>
      <div className="fo-ctas la-rev">
        <div>
          <div className="t">{L('fo.c.choix', 'Laquelle vous ressemble ?')}</div>
          <div className="fo-note" style={{ marginTop: 4 }}>{L('fo.c.choix.s', 'Dites-le-nous dans le formulaire : nous vous envoyons le dossier de la bonne formule.')}</div>
        </div>
        <div className="droite">
          <ChoixFormule L={L} valeur={formule} onChange={onFormule} nom="fo-choix-cmp" />
          <button type="button" className="fo-btn" onClick={onDossier}>{L('fo.dossier', 'Recevoir le dossier')}<Fl /></button>
        </div>
      </div>
    </div>
  )
}
