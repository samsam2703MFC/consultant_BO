import { useEffect, useState } from 'react'
import { EN, LANGS, pick, tr, type Lang } from './i18n'

/*
 * Brochure franchise — document imprimable A4.
 *
 * Reprend l'ensemble des informations de la landing (app/franchise/web/src/App.tsx)
 * SAUF la section vidéo (sans objet sur un support imprimé). Chaque section est
 * présentée l'une en dessous de l'autre, sur une seule colonne, et la mise en
 * page se pagine proprement en A4 (charte L'Atelier By : Gotham, rubis #8D1D2C,
 * crème #FCFBF8). Les photos du carrousel sont réparties sur les pages
 * (couverture + galerie « En images »).
 *
 * Rendu par main.tsx dès que l'URL contient ?brochure. Le bouton « Télécharger
 * notre brochure » de la landing ouvre cette page ; « Enregistrer en PDF »
 * (impression du navigateur) produit le PDF A4.
 *
 * Les contenus (photos, offre, chiffres, équipe) sont hydratés depuis l'API
 * (mêmes endpoints que la landing) avec repli sur les mêmes valeurs par défaut,
 * pour refléter le back office CRM tout en restant imprimable hors ligne.
 */

const RUBY = '#8D1D2C'
const INK = '#232220'
const CREAM = '#FCFBF8'
const SAND = '#F7EFE6'
const GOLD = '#F2C9A0'
const API = (import.meta.env.VITE_API_BASE as string) || './api'

// ---------- types partagés avec la landing ----------
// Champs « …En » : déduits du français par le serveur (?lang=en), jamais saisis.
type Photo = { src: string; tint: string; w: string; fr: string; sfr: string; nl: string; snl: string; en?: string; sen?: string }
type OfferItem = { t: string; b: string; tNl?: string; bNl?: string; tEn?: string; bEn?: string; label?: string; labelNl?: string; labelEn?: string; accent?: boolean }
type NumberItem = { value: number; suffix: string; suffixNl?: string; suffixEn?: string; label: string; labelNl?: string; labelEn?: string }
type NumbersContent = { items: NumberItem[]; note: string; noteNl?: string; noteEn?: string }
type TeamMember = { avatar: string; name: string; role: string; roleNl?: string; roleEn?: string; photo?: string }
type TeamGroup = { label: string; labelNl?: string; labelEn?: string; members: TeamMember[] }

// ---------- repli statique (identique à la landing) ----------
const FALLBACK_PHOTOS: Photo[] = [
  { src: 'img/sandwiches.png', tint: '#F1E3D0', w: '72%', fr: 'La boutique de Wavre', sfr: 'Cœur du Brabant wallon · depuis 2022', nl: 'De winkel in Waver', snl: 'hart van Waals-Brabant · sinds 2022', en: 'The Wavre shop', sen: 'Heart of Walloon Brabant · since 2022' },
  { src: 'img/croissant.png', tint: '#F6E7D6', w: '54%', fr: 'Viennoiseries ProdAtelier', sfr: 'livrées chaque matin', nl: 'Viennoiserie van ProdAtelier', snl: 'elke ochtend geleverd', en: 'ProdAtelier pastries', sen: 'delivered every morning' },
  { src: 'img/cake.png', tint: '#EFE7DA', w: '50%', fr: 'Pâtisserie fine', sfr: '100 % maison', nl: 'Fijne patisserie', snl: '100 % huisgemaakt', en: 'Fine patisserie', sen: '100% homemade' },
  { src: 'img/savoury-tart.png', tint: '#F5E9DC', w: '56%', fr: 'Le salé du midi', sfr: 'préparé sur place', nl: 'Hartig voor de middag', snl: 'ter plaatse bereid', en: 'Savoury lunch', sen: 'prepared on site' },
  { src: 'img/cupcake.png', tint: '#F6E7D6', w: '46%', fr: 'Créations de saison', sfr: 'éditions limitées', nl: 'Seizoenscreaties', snl: 'limited editions', en: 'Seasonal creations', sen: 'limited editions' },
  { src: 'img/bread-1.png', tint: '#F1E3D0', w: '58%', fr: 'Boulangerie au levain', sfr: 'cuite du jour', nl: 'Zuurdesembrood', snl: 'vers gebakken', en: 'Sourdough bakery', sen: 'baked fresh daily' },
]

const DEFAULT_OFFER: OfferItem[] = [
  { t: 'Production 100 % interne', b: 'Des produits premium et artisanaux, exclusifs, préparés et livrés par le franchiseur. Vous vendez, nous produisons.', tNl: '100 % interne productie', bNl: 'Premium en ambachtelijke producten, exclusief, bereid en geleverd door de franchisegever. U verkoopt, wij produceren.', tEn: EN['offre.c1t'], bEn: EN['offre.c1b'] },
  { t: 'Outil de gestion en temps réel', b: 'Franchise Buddy : pilotage financier quotidien, food-cost et planification, en un coup d’œil.', tNl: 'Beheertool in realtime', bNl: 'Franchise Buddy: dagelijkse financiële sturing, food-cost en planning, in één oogopslag.', tEn: EN['offre.c2t'], bEn: EN['offre.c2b'] },
  { t: 'Accompagnement de bout en bout', b: "Un interlocuteur dédié, du premier contact jusqu'au jour de l'ouverture — et au-delà.", tNl: 'Begeleiding van a tot z', bNl: 'Een vaste contactpersoon, van het eerste contact tot de opening — en daarna.', tEn: EN['offre.c3t'], bEn: EN['offre.c3b'] },
  { label: 'Financement facilité', labelNl: 'Vlotte financiering', t: "Démarrez dès 15 000 € d'apport", b: "Grâce à un système de prêts subordonnés accordés par le franchiseur, l'apport de départ peut descendre à 15 000 € — sous conditions, selon dossier (apport standard : 100 000 €).", tNl: 'Start vanaf 15.000 € inbreng', bNl: 'Dankzij een systeem van achtergestelde leningen van de franchisegever kan de startinbreng dalen tot 15.000 € — onder voorwaarden, afhankelijk van het dossier (standaardinbreng: 100.000 €).', accent: true, tEn: EN['offre.c4t'], bEn: EN['offre.c4b'], labelEn: EN['offre.c4label'] },
  { t: 'Marketing commun', b: "Une marque forte et des campagnes nationales, avec l'opportunité de communiquer localement.", tNl: 'Gemeenschappelijke marketing', bNl: 'Een sterk merk en nationale campagnes, met de kans om lokaal te communiceren.', tEn: EN['offre.c5t'], bEn: EN['offre.c5b'] },
  { t: "Étude d'implantation experte", b: "Analyse d'emplacement par Geoconsulting, conforme à la loi Laruelle et au DIP.", tNl: 'Vestigingsstudie door experts', bNl: 'Locatieanalyse door Geoconsulting, conform de wet-Laruelle en het PID.', tEn: EN['offre.c6t'], bEn: EN['offre.c6b'] },
  { t: 'Contrat éthique et transparent', b: 'Conforme à la Fédération Belge et Européenne de la Franchise.', tNl: 'Ethisch en transparant contract', bNl: 'Conform de Belgische en Europese Franchisefederatie.', tEn: EN['offre.c7t'], bEn: EN['offre.c7b'] },
  { t: 'Suivi marketing par des agences de qualité', b: 'Un accompagnement marketing assuré par des agences partenaires reconnues, au service de votre boutique.', tNl: 'Marketingopvolging door kwaliteitsbureaus', bNl: 'Marketingbegeleiding door erkende partnerbureaus, ten dienste van uw winkel.', tEn: EN['offre.c8t'], bEn: EN['offre.c8b'] },
]
const DEFAULT_NUMBERS: NumbersContent = {
  items: [
    { value: 5, suffix: ' %', label: 'de royalties', labelNl: "royalty's", labelEn: EN['chiffres.n1'] },
    { value: 20000, suffix: ' €', label: "de droit d'entrée", labelNl: 'instapvergoeding', labelEn: EN['chiffres.n2'] },
    { value: 9, suffix: ' ans', suffixNl: ' jaar', suffixEn: ' years', label: 'de durée de contrat', labelNl: 'contractduur', labelEn: EN['chiffres.n3'] },
    { value: 15000, suffix: ' €', label: 'pour démarrer votre boutique*', labelNl: 'om uw winkel te starten*', labelEn: EN['chiffres.n4'] },
  ],
  note: '*grâce à notre système de prêts subordonnés, sous conditions et selon dossier (apport standard : 100 000 €).',
  noteNl: '*dankzij ons systeem van achtergestelde leningen, onder voorwaarden en afhankelijk van het dossier (standaardinbreng: 100.000 €).',
  noteEn: EN['chiffres.note'],
}
const DEFAULT_TEAM: TeamGroup[] = [
  { label: 'Notre équipe', labelNl: 'Ons team', labelEn: EN['equipe.g1'], members: [
    { avatar: 'SV', name: 'Sam Verheyden', role: 'Stratégie', roleNl: 'Strategie', roleEn: EN['equipe.r1'] },
    { avatar: 'PB', name: 'Pierre Boseret', role: 'Recrutement', roleNl: 'Rekrutering', roleEn: EN['equipe.r2'] },
    { avatar: 'LV', name: 'Loïc Verheyden', role: 'Opérations', roleNl: 'Operations', roleEn: EN['equipe.r3'] },
  ] },
  { label: 'Les consultants', labelNl: 'De consultants', labelEn: EN['equipe.g2'], members: [
    { avatar: 'S', name: 'Stephano', role: 'Formation', roleNl: 'Opleiding', roleEn: EN['equipe.c1'] },
    { avatar: 'JB', name: 'Jean-Luc Bourchant', role: 'Produit', roleNl: 'Product', roleEn: EN['equipe.c2'] },
    { avatar: 'net', name: 'Collectif Marketing', role: 'Réseaux sociaux', roleNl: 'Sociale media', roleEn: EN['equipe.c3'] },
  ] },
]

// Boutiques du réseau (identique à la landing) : nom, localisation, exploitant, croissance, visuel, teinte.
// Aucun chiffre de performance ni nom d'exploitant : implantations réelles seules.
// [ville, clé de province, province en français, année, visuel, teinte] — la
// province et « depuis » se traduisent, la ville reste un nom propre.
const SHOPS: [string, string, string, number, string, string][] = [
  ['Halle', 'prov.bf', 'Brabant flamand', 2016, 'croissant.png', '#F6E7D6'],
  ['Corbais', 'prov.bw', 'Brabant wallon', 2018, 'cake.png', '#EFE7DA'],
  ['Gosselies', 'prov.hainaut', 'Hainaut', 2020, 'bread-1.png', '#F1E3D0'],
  ['Sombreffe', 'prov.namur', 'Namur', 2019, 'savoury-tart.png', '#F5E9DC'],
]

const PARCOURS: [string, string, string, string][] = [
  ['Découverte mutuelle', 'Un premier échange pour faire connaissance et vérifier que nos visions se rejoignent.', 'Wederzijdse kennismaking', 'Een eerste gesprek om kennis te maken en te zien of onze visies matchen.'],
  ["Journée d'immersion", "Une journée en boutique pour vivre le métier de l'intérieur.", 'Onderdompelingsdag', 'Een dag in de winkel om het vak van binnenuit te beleven.'],
  ['Analyse approfondie', 'Étude de votre profil, de votre projet et de votre montage financier.', 'Grondige analyse', 'Studie van uw profiel, uw project en uw financiële constructie.'],
  ['Remise du D.I.P.', "Le Document d'Information Précontractuelle vous est remis, suivi d'une période de réflexion obligatoire d'un mois avant toute signature.", 'Overhandiging van het D.I.P.', 'Het Precontractueel Informatiedocument wordt overhandigd, gevolgd door een verplichte bedenktijd van één maand vóór elke ondertekening.'],
  ["Recherche et analyse de l'emplacement", "Étude d'implantation par nos experts (Geoconsulting), conforme au cadre légal.", 'Zoektocht en analyse van de locatie', 'Vestigingsstudie door onze experts (Geoconsulting), conform het wettelijk kader.'],
  ['Signature du contrat de franchise', 'Un contrat éthique et transparent, conforme au DIP et à la loi Laruelle.', 'Ondertekening van het franchisecontract', 'Een ethisch en transparant contract, conform het PID en de wet Laruelle.'],
  ['Formation et planification', 'Vous vous formez au métier et au pilotage ; nous préparons l’ouverture ensemble.', 'Opleiding en planning', 'U wordt opgeleid; samen bereiden we de opening voor.'],
  ['Aménagement du point de vente', "Agencement aux standards de l'enseigne, clé en main.", 'Inrichting van het verkooppunt', 'Inrichting volgens de merkstandaarden, kant-en-klaar.'],
  ['Test avant ouverture', "Une répétition générale pour roder l'équipe et les process.", 'Test voor opening', 'Een generale repetitie om team en processen in te lopen.'],
  ['Ouverture accompagnée', 'Le jour J, nous sommes à vos côtés — et nous le restons après.', 'Begeleide opening', 'Op dag J staan we naast u — en dat blijven we nadien.'],
]

const PROFIL: [string, string, string?][] = [
  ['Motivé et rayonnant', 'Gemotiveerd en stralend'],
  ['Autonome', 'Zelfstandig'],
  ['Investi dans un projet stimulant', 'Betrokken bij een boeiend project'],
  ['Courageux', 'Moedig'],
  ["Sensible au détail et aux normes d'hygiène", 'Oog voor detail en hygiënenormen'],
  ['Capable de gérer une petite équipe', 'Een klein team kunnen leiden'],
  ['Expérience commerciale', 'Commerciële ervaring', 'atout'],
  ['Certificat de gestion', 'Getuigschrift bedrijfsbeheer', 'requis'],
]

/** Emplacements publiés depuis le CRM — la même source que la landing.
 *  La brochure portait sa propre liste de huit villes écrite en dur : deux
 *  vérités pour une seule question, dont une que personne ne pouvait corriger. */
type BrZone = { name: string; meta: string }

export default function Brochure() {
  // Langue reçue de la landing (?lang=nl|en), français par défaut.
  const [lang, setLang] = useState<Lang>(() => {
    const q = new URLSearchParams(location.search).get('lang')
    return q === 'nl' || q === 'en' ? q : 'fr'
  })
  const L = (fr: string, key?: string) => (key ? tr(lang, key, fr) : fr)
  const langQ = lang === 'fr' ? '' : `?lang=${lang}`

  const [photos, setPhotos] = useState<Photo[]>(FALLBACK_PHOTOS)
  const [offer, setOffer] = useState<OfferItem[]>(DEFAULT_OFFER)
  const [numbers, setNumbers] = useState<NumbersContent>(DEFAULT_NUMBERS)
  const [team, setTeam] = useState<TeamGroup[]>(DEFAULT_TEAM)
  const [zones, setZones] = useState<BrZone[]>([])

  useEffect(() => { document.title = L("Brochure Franchise — L'Atelier By", 'br.title'); try { document.documentElement.lang = lang } catch { /* hors navigateur */ } }, [lang])

  // Hydratation depuis le back office (mêmes endpoints que la landing), avec
  // repli silencieux sur les valeurs par défaut pour rester imprimable hors ligne.
  useEffect(() => {
    let alive = true
    fetch(`${API}/photos${langQ}`).then((r) => (r.ok ? r.json() : null)).then((j) => {
      if (alive && j && Array.isArray(j.photos) && (j.ready || j.photos.length)) setPhotos(j.photos)
    }).catch(() => {})
    fetch(`${API}/content${langQ}`).then((r) => (r.ok ? r.json() : null)).then((j) => {
      if (!alive || !j) return
      if (Array.isArray(j.offer) && j.offer.length) setOffer(j.offer)
      if (j.numbers && Array.isArray(j.numbers.items) && j.numbers.items.length) setNumbers(j.numbers)
      if (Array.isArray(j.team) && j.team.length) setTeam(j.team)
    }).catch(() => {})
    fetch(`${API}/zones${langQ}`).then((r) => (r.ok ? r.json() : null)).then((j) => {
      if (alive && j && Array.isArray(j.zones)) setZones(j.zones)
    }).catch(() => {})
    return () => { alive = false }
  }, [langQ])

  const nfmt = (n: number) => Math.round(n).toLocaleString('fr-BE').replace(/[  ]/g, ' ')
  const cover = photos[0] || FALLBACK_PHOTOS[0]
  const members = team.flatMap((g) => g.members)

  return (
    <div className="br-root">
      <style>{BROCHURE_CSS}</style>

      {/* Barre d'action — écran uniquement (masquée à l'impression) */}
      <div className="br-toolbar">
        <a className="br-tb-back" href="./">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="M19 12H5M11 19l-7-7 7-7" /></svg>
          {L('Retour au site', 'br.back')}
        </a>
        <div className="br-tb-right">
          <div className="br-tb-lang">
            {LANGS.map((code) => <button key={code} className={lang === code ? 'on' : ''} onClick={() => setLang(code)}>{code.toUpperCase()}</button>)}
          </div>
          <button className="br-tb-print" onClick={() => window.print()}>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z" /></svg>
            {L('Imprimer / Enregistrer en PDF', 'br.print')}
          </button>
        </div>
      </div>

      <div className="br-doc">

        {/* ============ COUVERTURE ============ */}
        <section className="br-sec br-cover">
          <div className="br-cover-top">
            <img className="br-logo" src="img/logo.png" alt="L'Atelier By" />
            <span className="br-eyebrow">{L('Franchise · Belgique depuis 2004', 'hero.kicker')}</span>
          </div>
          <h1 className="br-h1">
            {L('Rejoindre les franchises', 'hero.title.a')} <span style={{ color: RUBY, whiteSpace: 'nowrap' }}>{L('Atelier By', 'hero.title.b')}</span>
          </h1>
          <p className="br-lede br-cover-lede">{L('Enseigne belge de boulangerie sucré-salé fondée en 2004, développée en franchise depuis 2021 — et accessible sans aucune expérience en boulangerie.', 'hero.lede')}</p>
          <div className="br-hook">
            <span className="br-hook-t">{L("Démarrez votre boutique dès 15 000 € d'apport", 'hero.hook')}<span style={{ color: RUBY }}>*</span></span>
            <span className="br-hook-s">{L('*sous conditions, selon dossier', 'hero.hooknote')}</span>
          </div>
          <PhotoCard ph={cover} lang={lang} wide />
        </section>

        {/* ============ CHIFFRES CLÉS ============ */}
        <section className="br-sec br-nums">
          <div className="br-nums-head">{L('Chiffres clés', 'chiffres.eyebrow')}<span>{L('Un modèle qui a fait ses preuves', 'chiffres.title')}</span></div>
          <div className="br-nums-row">
            {numbers.items.slice(0, 4).map((n, i) => (
              <div key={i} className="br-num" style={{ borderLeft: i === 0 ? 'none' : '1px solid rgba(255,255,255,.16)' }}>
                <div className="br-num-v" style={{ color: i === Math.min(numbers.items.length, 4) - 1 ? GOLD : '#fff' }}>{nfmt(n.value)}{pick(lang, n.suffix, n.suffixNl, n.suffixEn)}</div>
                <div className="br-num-l">{pick(lang, n.label, n.labelNl, n.labelEn)}</div>
              </div>
            ))}
          </div>
          <div className="br-nums-note">{pick(lang, numbers.note, numbers.noteNl, numbers.noteEn)}</div>
        </section>

        {/* ============ 01 · RÉSEAU ============ */}
        <section className="br-sec">
          <SecHead n="01" eyebrow={L('Notre réseau', 'reseau.eyebrow')} title={L('4 boutiques en Wallonie et Brabant', 'reseau.title')} />
          <p className="br-lede">{L('De Halle à Sombreffe, nos boutiques sont alimentées chaque jour par nos ateliers de production : un atelier central et plusieurs franchisés producteurs. Un maillage régional, une production maîtrisée en interne.', 'reseau.lede')}</p>
          <div className="br-shops">
            {SHOPS.map(([name, provKey, provFr, year, img, bg]) => (
              <div key={name} className="br-shop">
                <div className="br-shop-img" style={{ background: bg }}><img src={`img/${img}`} alt="" /></div>
                <div className="br-shop-body">
                  <div className="br-shop-top"><span className="br-shop-name">{name}</span></div>
                  <div className="br-shop-loc">{L(provFr, provKey)} · {L('depuis', 'shops.since')} {year}</div>
                </div>
              </div>
            ))}
          </div>
          <div className="br-keyline">« {L('Un modèle éprouvé, réplicable, avec une production 100 % maîtrisée en interne.', 'reseau.key').replace(/^«\s*|\s*»$/g, '')} »</div>
        </section>

        {/* ============ 02 · EN IMAGES ============ */}
        <section className="br-sec">
          <SecHead n="02" eyebrow={L('En images', 'photos.eyebrow')} title={L('La vie du réseau, en grand', 'photos.title')} />
          <p className="br-lede">{L('Boutiques, vitrines et savoir-faire : un aperçu du quotidien.', 'photos.lede')}</p>
          <div className="br-gallery">
            {photos.slice(0, 6).map((ph, i) => <PhotoCard key={i} ph={ph} lang={lang} />)}
          </div>
        </section>

        {/* ============ 03 · OFFRE ============ */}
        <section className="br-sec">
          <SecHead n="03" eyebrow={L('Ce que nous offrons', 'offre.eyebrow')} title={L("Un accompagnement complet, du premier contact à l'ouverture", 'offre.title')} />
          <p className="br-lede">{L("Tout ce dont vous avez besoin pour lancer et piloter votre boutique — la production, les outils, le financement et l'humain.", 'offre.lede')}</p>
          <div className="br-offer">
            {offer.map((c, i) => {
              const t = pick(lang, c.t, c.tNl, c.tEn)
              const b = pick(lang, c.b, c.bNl, c.bEn)
              const lab = c.label ? pick(lang, c.label, c.labelNl, c.labelEn) : undefined
              return (
                <div key={i} className={'br-offer-card' + (c.accent ? ' accent' : '')}>
                  {lab && <span className="br-offer-label">{lab}</span>}
                  <div className="br-offer-t">{t}</div>
                  <div className="br-offer-b">{b}</div>
                </div>
              )
            })}
          </div>
        </section>

        {/* ============ TÉMOIGNAGE ============ */}
        <section className="br-sec br-quote">
          <svg width="28" height="28" viewBox="0 0 24 24" fill={RUBY} style={{ opacity: 0.5, flex: '0 0 auto' }}><path d="M7 7h4v4a4 4 0 0 1-4 4V7zm8 0h4v4a4 4 0 0 1-4 4V7z" /></svg>
          <div>
            <p className="br-quote-t">{L("« On m'a accompagnée à chaque étape. Je ne suis pas boulangère, et pourtant j'ai ouvert ma boutique sereinement. »", 'equipe.quote')}</p>
            <div className="br-quote-a"><span className="br-quote-av">H</span><div><b>Harmonie</b><span>{L('Franchisée à Sombreffe', 'equipe.qrole')}</span></div></div>
          </div>
        </section>

        {/* ============ 05 · L'ÉQUIPE ============ */}
        <section className="br-sec">
          <SecHead n="05" eyebrow={L("L'équipe", 'equipe.eyebrow')} title={L('Des personnes réelles derrière chaque étape', 'equipe.title')} />
          <div className="br-team">
            {members.slice(0, 6).map((m, i) => (
              <div key={i} className="br-member">
                <span className="br-member-av">{m.avatar === 'net' ? '•••' : (m.avatar || m.name.split(/\s+/).map((w) => w[0] || '').join('').slice(0, 2).toUpperCase())}</span>
                <div><b>{m.name}</b><span>{pick(lang, m.role, m.roleNl, m.roleEn)}</span></div>
              </div>
            ))}
          </div>
        </section>

        {/* ============ 06 · LE PARCOURS ============ */}
        <section className="br-sec">
          <SecHead n="06" eyebrow={L('Le parcours de lancement', 'parcours.eyebrow')} title={L("Dix étapes, de la découverte à l'ouverture", 'parcours.title')} />
          <div className="br-timeline">
            {PARCOURS.map(([tfr, sfr, tnl, snl], i) => (
              <div key={i} className="br-step">
                <div className={'br-step-n' + (i === PARCOURS.length - 1 ? ' last' : '')}>{i === PARCOURS.length - 1
                  ? <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M4 9l1.5-4h13L20 9M4 9v10h16V9M4 9h16" /><path d="M9 19v-6h6v6" /></svg>
                  : i + 1}</div>
                <div className="br-step-body">
                  <div className="br-step-t">{pick(lang, tfr, tnl, EN[`parcours.s${i + 1}`])}</div>
                  <div className="br-step-s">{pick(lang, sfr, snl, EN[`parcours.s${i + 1}b`])}</div>
                </div>
              </div>
            ))}
          </div>
        </section>

        {/* ============ 07 · PROFIL ============ */}
        <section className="br-sec">
          <SecHead n="07" eyebrow={L('Profil recherché', 'profil.eyebrow')} title={L('Et si c’était vous ?', 'profil.title')} />
          <p className="br-lede" style={{ marginBottom: 12 }}>{L("Aucune formation en boulangerie n'est nécessaire — nous vous formons. Ne pas être boulanger est même un avantage.", 'profil.hlbody')}</p>
          <div className="br-chips">
            {PROFIL.map(([fr, nl, tag], i) => (
              <span key={i} className={'br-chip' + (tag === 'requis' ? ' req' : tag === 'atout' ? ' atout' : '')}>
                <span className="br-chip-dot" />{pick(lang, fr, nl, EN[`profil.p${i + 1}`])}
                {tag && <em>{tag === 'requis' ? L('Requis', 'profil.p8t') : L('Atout', 'profil.p7t')}</em>}
              </span>
            ))}
          </div>
        </section>

        {/* ============ 08 · ZONES ============ */}
        <section className="br-sec">
          <SecHead n="08" eyebrow={L("Opportunités d'implantation", 'zones.eyebrow')} title={L('Des zones disponibles, partout en Belgique', 'zones.title')} />
          <p className="br-lede" style={{ marginBottom: 12 }}>{L('Nous étudions les implantations dans toute la Wallonie, le Brabant et la Flandre. Voici les emplacements ouverts aujourd’hui — dites-nous le vôtre.', 'zones.lede')}</p>
          {zones.length > 0 && (
            <div className="br-zones">{zones.map((z) => <span key={z.name} className="br-zone">{z.name}</span>)}</div>
          )}
          <p className="br-note">{L("Votre commune n'est pas dans la liste ? Elle est peut-être disponible. Parlons-en.", 'zones.note')}</p>
        </section>

        {/* ============ 09 · CONTACT ============ */}
        <section className="br-sec br-contact">
          <div className="br-contact-l">
            <div className="br-contact-eyebrow">{L('Parlons de votre projet', 'contact.title')}</div>
            <p className="br-contact-lede">{L('Contactez-nous et nous vous recontacterons dans les plus brefs délais pour organiser une présentation détaillée.', 'contact.lede')}</p>
            <div className="br-contact-row">
              <span><b>E-mail</b>franchise@atelierby.be</span>
              <span><b>{L('Téléphone', 'contact.phone')}</b>0486.13.25.77</span>
              <span><b>Web</b>atelierby.be</span>
            </div>
          </div>
          <img className="br-contact-logo" src="img/logo-white.png" alt="L'Atelier By" />
        </section>

      </div>
    </div>
  )
}

// ---------- sous-composants ----------

/** Carte photo façon carrousel : produit détouré sur fond teinté, ou photo
 *  pleine (téléversée) en couverture, avec légende. */
function PhotoCard({ ph, lang, wide }: { ph: Photo; lang: Lang; wide?: boolean }) {
  const title = pick(lang, ph.fr, ph.nl, ph.en)
  const sub = pick(lang, ph.sfr, ph.snl, ph.sen)
  const cover = !ph.w || /^(https?:)?\//.test(ph.src)   // photo pleine (téléversée)
  return (
    <figure className={'br-photo' + (wide ? ' wide' : '')} style={{ background: ph.tint || '#F1E3D0' }}>
      <img src={ph.src} alt={title} className={cover ? 'cover' : 'contain'} />
      <figcaption><b>{title}</b>{sub && <span>{sub}</span>}</figcaption>
    </figure>
  )
}

function SecHead({ n, eyebrow, title }: { n: string; eyebrow: string; title: string }) {
  return (
    <div className="br-sechead">
      <span className="br-eyebrow"><span className="br-num-tag">{n}</span>{eyebrow}</span>
      <h2 className="br-h2">{title}</h2>
    </div>
  )
}

// ---------- feuille de style (auto-contenue, imprimable) ----------
const BROCHURE_CSS = `
.br-root { --ruby:${RUBY}; --ink:${INK}; --cream:${CREAM}; --sand:${SAND}; --gold:${GOLD};
  font-family:'Gotham',-apple-system,system-ui,sans-serif; color:var(--ink); -webkit-font-smoothing:antialiased;
  background:#E7E2D9; min-height:100vh; padding:84px 0 48px; }

/* ---- barre d'action (écran) ---- */
.br-toolbar { position:fixed; top:0; left:0; right:0; z-index:50; height:60px; display:flex; align-items:center; justify-content:space-between;
  padding:0 22px; background:rgba(252,251,248,.94); backdrop-filter:blur(10px); border-bottom:1px solid rgba(35,34,32,.1); }
.br-tb-back { display:inline-flex; align-items:center; gap:8px; text-decoration:none; color:#5C5950; font-size:13px; font-weight:600; }
.br-tb-back:hover { color:var(--ruby); }
.br-tb-right { display:flex; align-items:center; gap:12px; }
.br-tb-lang { display:inline-flex; gap:2px; border:1px solid rgba(35,34,32,.14); border-radius:999px; padding:3px; }
.br-tb-lang button { border:none; background:transparent; color:#8A847C; font:inherit; font-size:11px; font-weight:600; letter-spacing:.06em; padding:5px 11px; border-radius:999px; cursor:pointer; }
.br-tb-lang button.on { background:var(--ink); color:var(--cream); }
.br-tb-print { display:inline-flex; align-items:center; gap:9px; border:none; background:var(--ruby); color:#fff; font:inherit; font-size:13px; font-weight:600; padding:10px 18px; border-radius:999px; cursor:pointer; }
.br-tb-print:hover { filter:brightness(1.08); }

/* ---- document A4 (une seule colonne, sections empilées) ---- */
.br-doc { width:210mm; margin:0 auto; background:var(--cream); box-shadow:0 12px 40px -12px rgba(35,34,32,.4);
  padding:15mm; box-sizing:border-box; }
.br-sec { break-inside:avoid; page-break-inside:avoid; }
.br-sec + .br-sec { margin-top:20px; }

/* ---- typographie partagée ---- */
.br-eyebrow { display:inline-flex; align-items:center; gap:10px; font-size:10.5px; letter-spacing:.22em; text-transform:uppercase; color:#8A847C; font-weight:600; }
.br-num-tag { color:var(--ruby); font-weight:700; }
.br-h1 { font-weight:400; font-size:40px; line-height:1.07; letter-spacing:-.025em; margin:20px 0 0; max-width:18ch; }
.br-h2 { font-weight:400; font-size:26px; line-height:1.12; letter-spacing:-.02em; margin:6px 0 0; max-width:24ch; }
.br-lede { font-size:13px; line-height:1.6; color:#5C5950; margin:11px 0 0; max-width:74ch; }
.br-sechead { border-bottom:1px solid rgba(35,34,32,.12); padding-bottom:12px; }
.br-note { font-size:11px; line-height:1.5; color:#8A847C; margin:12px 0 0; }

/* ---- carte photo : ratio d'image préservé (jamais déformé), padding constant ----
   Les visuels détourés (produits) sont « contain » et respirent grâce au padding
   de la carte ; les photos pleines téléversées remplissent la carte en « cover »
   (recadrage centré, sans étirement). L'aspect-ratio fixe des cartes garde une
   grille régulière quelle que soit la largeur de colonne. */
.br-photo { position:relative; border-radius:14px; border:1px solid rgba(35,34,32,.1); overflow:hidden; display:flex; align-items:center; justify-content:center; aspect-ratio:4/3; }
.br-photo.wide { aspect-ratio:16/6.5; margin-top:20px; }
.br-photo img { display:block; }
/* contain : image entière (ratio préservé), avec une marge de respiration = padding */
.br-photo img.contain { max-width:78%; max-height:74%; width:auto; height:auto; filter:drop-shadow(0 14px 22px rgba(60,40,20,.26)); }
.br-photo img.cover { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center; }
.br-photo figcaption { position:absolute; left:0; right:0; bottom:0; padding:22px 14px 10px; background:linear-gradient(to top,rgba(28,20,12,.6) 26%,rgba(28,20,12,0)); color:#fff; }
.br-photo figcaption b { display:block; font-size:12.5px; font-weight:600; }
.br-photo figcaption span { font-size:10.5px; opacity:.86; }

/* ---- couverture ---- */
.br-cover-top { display:flex; align-items:center; justify-content:space-between; }
.br-logo { height:26px; width:auto; display:block; }
.br-cover-lede { font-size:15px; max-width:60ch; margin-top:16px; }
.br-hook { display:inline-flex; flex-direction:column; gap:5px; background:#fff; border:1px solid rgba(35,34,32,.1); border-left:3px solid var(--ruby); border-radius:12px; padding:16px 22px; margin-top:22px; }
.br-hook-t { font-size:16.5px; font-weight:500; letter-spacing:-.01em; }
.br-hook-s { font-size:11.5px; color:#8A847C; }

/* ---- chiffres clés (bandeau sombre) ---- */
.br-nums { background:var(--ink); border-radius:16px; padding:22px 26px; color:#fff; }
.br-nums-head { display:flex; align-items:baseline; gap:12px; font-size:10.5px; letter-spacing:.2em; text-transform:uppercase; color:var(--gold); font-weight:600; margin-bottom:16px; }
.br-nums-head span { text-transform:none; letter-spacing:-.01em; font-size:15px; color:rgba(255,255,255,.9); font-weight:400; }
.br-nums-row { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; }
.br-num { padding:0 12px; text-align:center; }
.br-num-v { font-weight:600; font-size:28px; line-height:1.1; letter-spacing:-.02em; }
.br-num-l { font-size:11.5px; color:rgba(255,255,255,.72); margin-top:8px; line-height:1.4; }
.br-nums-note { font-size:10px; color:rgba(255,255,255,.5); margin-top:16px; line-height:1.5; }

/* ---- réseau ---- */
.br-shops { display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-top:16px; }
.br-shop { background:#fff; border:1px solid rgba(35,34,32,.1); border-radius:13px; overflow:hidden; }
.br-shop-img { height:80px; display:flex; align-items:center; justify-content:center; }
.br-shop-img img { max-height:64px; max-width:74%; }
.br-shop-body { padding:11px 13px; }
.br-shop-top { display:flex; align-items:baseline; justify-content:space-between; gap:6px; }
.br-shop-name { font-size:14.5px; font-weight:600; letter-spacing:-.01em; }
.br-shop-growth { font-size:10.5px; font-weight:600; color:#1E7A4B; background:#E7F2EA; border-radius:20px; padding:2px 7px; white-space:nowrap; }
.br-shop-loc { font-size:11px; color:#8A847C; margin-top:3px; }
.br-shop-op { font-size:11px; color:#5C5950; margin-top:5px; }
.br-keyline { text-align:center; font-size:16px; font-weight:400; color:var(--ink); letter-spacing:-.01em; line-height:1.4; margin:18px auto 0; max-width:54ch;
  background:var(--sand); border:1px solid rgba(141,29,44,.14); border-radius:14px; padding:16px 22px; }

/* ---- galerie ---- */
.br-gallery { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-top:16px; }

/* ---- offre ---- */
.br-offer { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:16px; }
.br-offer-card { background:#fff; border:1px solid rgba(35,34,32,.1); border-radius:12px; padding:15px 17px; }
.br-offer-card.accent { grid-column:span 2; background:var(--ruby); border-color:var(--ruby); color:#fff; }
.br-offer-label { display:inline-block; font-size:9px; letter-spacing:.14em; text-transform:uppercase; color:var(--gold); font-weight:700; margin-bottom:5px; }
.br-offer-t { font-size:14px; font-weight:600; letter-spacing:-.01em; margin-bottom:5px; }
.br-offer-card.accent .br-offer-t { font-size:17px; }
.br-offer-b { font-size:11.5px; line-height:1.55; color:#7A756C; }
.br-offer-card.accent .br-offer-b { color:rgba(255,255,255,.86); font-size:12px; }

/* ---- témoignage ---- */
.br-quote { display:flex; align-items:center; gap:18px; background:var(--sand); border:1px solid rgba(141,29,44,.14); border-radius:16px; padding:22px 24px; }
.br-quote-t { font-weight:400; font-size:17px; line-height:1.42; letter-spacing:-.01em; margin:0 0 14px; max-width:58ch; }
.br-quote-a { display:flex; align-items:center; gap:11px; }
.br-quote-av { width:40px; height:40px; border-radius:50%; background:var(--ruby); color:var(--gold); display:flex; align-items:center; justify-content:center; font-size:15px; font-weight:600; flex:0 0 auto; }
.br-quote-a b { font-size:13.5px; font-weight:600; display:block; }
.br-quote-a span { font-size:11.5px; color:#8A847C; }

/* ---- équipe ---- */
.br-team { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-top:16px; }
.br-member { display:flex; align-items:center; gap:12px; background:#fff; border:1px solid rgba(35,34,32,.1); border-radius:13px; padding:13px 15px; }
.br-member-av { width:42px; height:42px; border-radius:50%; background:#EFE1D2; color:var(--ruby); display:flex; align-items:center; justify-content:center; font-size:14px; font-weight:600; flex:0 0 auto; letter-spacing:.02em; }
.br-member b { font-size:13.5px; font-weight:600; display:block; letter-spacing:-.01em; }
.br-member span { font-size:11.5px; color:#8A847C; }

/* ---- parcours ---- */
.br-timeline { position:relative; margin-top:16px; padding-left:2px; }
.br-timeline::before { content:''; position:absolute; left:17px; top:14px; bottom:14px; width:2px; background:rgba(141,29,44,.18); }
.br-step { display:flex; gap:16px; align-items:flex-start; padding:7px 0; position:relative; }
.br-step-n { width:36px; height:36px; border-radius:50%; background:#fff; border:2px solid var(--ruby); color:var(--ruby); display:flex; align-items:center; justify-content:center; font-size:14px; font-weight:600; flex:0 0 auto; z-index:1; }
.br-step-n.last { background:var(--ruby); color:var(--gold); }
.br-step-body { padding-top:6px; }
.br-step-t { font-size:14px; font-weight:600; letter-spacing:-.01em; }
.br-step-s { font-size:11.5px; color:#7A756C; line-height:1.5; margin-top:2px; max-width:70ch; }

/* ---- profil ---- */
.br-chips { display:flex; flex-wrap:wrap; gap:9px; }
.br-chip { display:inline-flex; align-items:center; gap:8px; background:#fff; border:1px solid rgba(35,34,32,.12); border-radius:999px; padding:9px 15px; font-size:13px; }
.br-chip-dot { width:6px; height:6px; border-radius:50%; background:var(--ruby); }
.br-chip.atout { background:var(--sand); border-color:rgba(141,29,44,.18); }
.br-chip.req { background:var(--ink); color:#fff; }
.br-chip.req .br-chip-dot { background:var(--gold); }
.br-chip em { font-style:normal; font-size:9.5px; text-transform:uppercase; letter-spacing:.08em; color:#8A847C; }
.br-chip.req em { color:var(--gold); }

/* ---- zones ---- */
.br-zones { display:flex; flex-wrap:wrap; gap:9px; }
.br-zone { background:var(--sand); border:1px solid rgba(35,34,32,.1); border-radius:999px; padding:8px 15px; font-size:13px; }

/* ---- contact ---- */
.br-contact { display:flex; align-items:center; justify-content:space-between; gap:20px; background:var(--ink); border-radius:16px; padding:24px 28px; }
.br-contact-eyebrow { font-size:19px; font-weight:400; color:#fff; letter-spacing:-.01em; }
.br-contact-lede { font-size:12.5px; color:rgba(255,255,255,.66); line-height:1.55; margin:8px 0 16px; max-width:50ch; }
.br-contact-row { display:flex; gap:28px; flex-wrap:wrap; }
.br-contact-row span { display:flex; flex-direction:column; font-size:13.5px; color:#fff; }
.br-contact-row b { font-size:9.5px; letter-spacing:.12em; text-transform:uppercase; color:var(--gold); font-weight:600; margin-bottom:4px; }
.br-contact-logo { height:28px; width:auto; flex:0 0 auto; }

/* ---- impression : A4, sections empilées, sans coupure interne ---- */
@media print {
  @page { size:A4; margin:15mm; }
  html, body { background:#fff !important; margin:0 !important; }
  .br-root { background:#fff !important; padding:0 !important; min-height:0 !important; }
  .br-toolbar { display:none !important; }
  .br-doc { width:auto !important; margin:0 !important; padding:0 !important; box-shadow:none !important; background:#fff !important; }
  .br-sec + .br-sec { margin-top:16px; }
  .br-root, .br-doc, .br-sec, .br-nums, .br-contact, .br-offer-card.accent, .br-chip.req, .br-photo, .br-shop-growth, .br-step-n.last, .br-quote, .br-keyline, .br-zone, .br-chip.atout {
    -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; }
}

/* ---- écran étroit : aperçu adapté (sans changer le format d'impression) ---- */
@media screen and (max-width:820px) {
  .br-doc { width:100%; }
}
`
