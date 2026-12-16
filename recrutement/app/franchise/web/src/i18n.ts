// Traductions de la page franchise (clés reprises du prototype, data-i18n).
// Le français est le texte source, écrit dans le JSX ; L(key, fr) rend le
// français ou la valeur de la langue choisie — et le français si une clé
// manque, jamais un texte vide.
//
// Néerlandais : flamand de Belgique, vouvoiement (« u »). Anglais : britannique.
export type Lang = 'fr' | 'nl' | 'en'
export const LANGS: Lang[] = ['fr', 'nl', 'en']

export const NL: Record<string, string> = {
  'nav.reseau': 'Ons netwerk', 'nav.offre': 'Ons aanbod', 'nav.videos': "Video's", 'nav.chiffres': 'Kerncijfers',
  'nav.equipe': 'Het team', 'nav.parcours': 'Het traject', 'nav.profil': 'Profiel', 'nav.zones': 'Vestigingen', 'nav.contact': 'Contact',
  'cta': 'Inloggen', 'cta.contact': 'Contacteer ons', 'cta.line1': 'Meer weten over ons model?', 'cta.line2': 'Klaar om te starten?',
  'hero.kicker': 'België · sinds 2004',
  'hero.title.a': 'Word franchisenemer bij', 'hero.title.b': 'Atelier By',
  'hero.lede': 'Belgisch bakkerijmerk (zoet & hartig), opgericht in 2004, in franchise sinds 2021 — en toegankelijk zonder enige bakkerijervaring.',
  'hero.hook': "Start uw eigen zaak vanaf 15.000 € inbreng", 'hero.hooknote': '*onder voorwaarden, afhankelijk van het dossier',
  'hero.discover': 'Ontdek het aanbod',
  'reseau.eyebrow': 'Ons netwerk', 'reseau.title': '4 winkels in Wallonië en Brabant',
  'reseau.lede': 'Van Halle tot Sombreffe worden onze winkels elke dag bevoorraad door onze productieateliers: een centraal atelier en meerdere producerende franchisenemers. Eén regionaal netwerk, een productie die volledig intern wordt beheerst.',
  'reseau.prodname': 'Onze productieateliers', 'reseau.prod': 'Centraal atelier + producerende franchisenemers',
  'reseau.key': '« Een beproefd, repliceerbaar model, met een productie die 100 % intern wordt beheerst. »',
  'offre.eyebrow': 'Wat wij bieden', 'offre.title': 'Volledige begeleiding, van eerste contact tot opening',
  'offre.lede': 'Alles wat u nodig hebt om uw winkel te lanceren en te sturen — productie, tools, financiering en mensen.',
  'offre.c1t': '100 % interne productie', 'offre.c1b': 'Premium en ambachtelijke producten, exclusief, bereid en geleverd door de franchisegever. U verkoopt, wij produceren.',
  'offre.c2t': 'Beheertool in realtime', 'offre.c2b': 'Franchise Buddy: dagelijkse financiële sturing, food-cost en planning, in één oogopslag.',
  'offre.c3t': 'Begeleiding van a tot z', 'offre.c3b': 'Een vaste contactpersoon, van het eerste contact tot de opening — en daarna.',
  'offre.c4label': 'Vlotte financiering', 'offre.c4t': 'Start vanaf 15.000 € inbreng',
  'offre.c4b': 'Dankzij een systeem van achtergestelde leningen van de franchisegever kan de startinbreng dalen tot 15.000 € — onder voorwaarden, afhankelijk van het dossier (standaardinbreng: 100.000 €).',
  'offre.c5t': 'Gemeenschappelijke marketing', 'offre.c5b': 'Een sterk merk en nationale campagnes, met de kans om lokaal te communiceren.',
  'offre.c6t': 'Vestigingsstudie door experts', 'offre.c6b': 'Locatieanalyse door Geoconsulting, conform de wet-Laruelle en het PID.',
  'offre.c7t': 'Ethisch en transparant contract', 'offre.c7b': 'Conform de Belgische en Europese Franchisefederatie.',
  'offre.c8t': 'Marketingopvolging door kwaliteitsbureaus', 'offre.c8b': 'Marketingbegeleiding door erkende partnerbureaus, ten dienste van uw winkel.',
  'photos.eyebrow': "In foto's", 'photos.title': 'Het netwerk, in het groot',
  'photos.lede': "Winkels, vitrines en vakmanschap: een blik op het dagelijkse leven. De carrousel schuift vanzelf — navigeer met de pijl, of met de vinger op mobiel.",
  'photos.prev': 'Vorige foto', 'photos.next': 'Volgende foto', 'photos.auto': 'Schuift automatisch · pauze bij aanwijzen',
  'videos.eyebrow': 'In beeld', 'videos.title': 'Het netwerk, verteld door wie het beleeft',
  'videos.lede': 'Winkelbeleving, trajecten van franchisenemers, achter de schermen van de productie.',
  'videos.soon': 'Binnenkort', 'videos.prev': 'Vorige video', 'videos.next': 'Volgende video',
  'temoin.eyebrow': 'Zij hebben het gedaan',
  'equipe.quote': '« Ik werd bij elke stap begeleid. Ik ben geen bakker, en toch heb ik mijn winkel rustig kunnen openen. »',
  'equipe.qrole': 'Franchisenemer in Sombreffe',
  'chiffres.eyebrow': 'Kerncijfers', 'chiffres.title': 'Een bewezen model',
  'chiffres.n1': "royalty's", 'chiffres.n2': 'instapvergoeding', 'chiffres.n3': 'contractduur', 'chiffres.n4': 'om uw winkel te starten*',
  'chiffres.note': '*dankzij ons systeem van achtergestelde leningen, onder voorwaarden en afhankelijk van het dossier (standaardinbreng: 100.000 €).',
  'equipe.eyebrow': 'Het team', 'equipe.title': 'Echte mensen achter elke stap',
  'equipe.lede': 'Van directie tot productie, een team dat u begeleidt op elk moment van uw project.',
  'equipe.g1': 'Ons team', 'equipe.g2': 'De consultants',
  'equipe.r1': 'Strategie', 'equipe.r2': 'Rekrutering', 'equipe.r3': 'Operations',
  'equipe.c1': 'Opleiding', 'equipe.c2': 'Product', 'equipe.c3': 'Sociale media',
  'parcours.eyebrow': 'Het lanceringstraject', 'parcours.title': 'Tien stappen, van kennismaking tot opening',
  'parcours.lede': 'Een duidelijk en uitgestippeld pad — u weet altijd waar u staat en wat er volgt.',
  'parcours.s1': 'Wederzijdse kennismaking', 'parcours.s1b': 'Een eerste gesprek om kennis te maken en te zien of onze visies matchen.',
  'parcours.s2': 'Onderdompelingsdag', 'parcours.s2b': 'Een dag in de winkel om het vak van binnenuit te beleven.',
  'parcours.s3': 'Grondige analyse', 'parcours.s3b': 'Studie van uw profiel, uw project en uw financiële constructie.',
  'parcours.s4': 'Overhandiging van het D.I.P.', 'parcours.s4b': 'Het Precontractueel Informatiedocument wordt u overhandigd, gevolgd door een verplichte bedenktijd van één maand vóór elke ondertekening.',
  'parcours.s5': 'Zoektocht en analyse van de locatie', 'parcours.s5b': 'Vestigingsstudie door onze experts (Geoconsulting), conform het wettelijk kader.',
  'parcours.s6': 'Ondertekening van het franchisecontract', 'parcours.s6b': 'Een ethisch en transparant contract, conform het PID en de wet Laruelle.',
  'parcours.s7': 'Opleiding en planning', 'parcours.s7b': 'U wordt opgeleid; samen bereiden we de opening voor.',
  'parcours.s8': 'Inrichting van het verkooppunt', 'parcours.s8b': 'Inrichting volgens de merkstandaarden, kant-en-klaar.',
  'parcours.s9': 'Test voor opening', 'parcours.s9b': 'Een generale repetitie om het team en de processen in te lopen.',
  'parcours.s10': 'Begeleide opening', 'parcours.s10b': 'Op dag J staan we naast u — en dat blijven we nadien.',
  'profil.eyebrow': 'Gezocht profiel', 'profil.title': 'En als u het was?',
  'profil.lede': "We zoeken vooral persoonlijkheden. Dit is wat echt telt om te slagen met L'Atelier By.",
  'profil.hl': 'Goed nieuws', 'profil.hlbody': 'Geen enkele bakkersopleiding is nodig — wij leiden u op. Geen bakker zijn is zelfs een voordeel.',
  'profil.p1': 'Gemotiveerd en stralend', 'profil.p2': 'Zelfstandig', 'profil.p3': 'Betrokken bij een boeiend project',
  'profil.p4': 'Moedig', 'profil.p5': 'Oog voor detail en hygiënenormen', 'profil.p6': 'In staat een klein team te leiden',
  'profil.p7': 'Commerciële ervaring', 'profil.p7t': 'Troef', 'profil.p8': 'Getuigschrift bedrijfsbeheer', 'profil.p8t': 'Vereist',
  'zones.eyebrow': 'Vestigingskansen', 'zones.title': 'Beschikbare zones, overal in België',
  'zones.lede': 'Wij bestuderen vestigingen in heel Wallonië, Brabant en Vlaanderen. Hier de vandaag beschikbare locaties — vertel ons de uwe.',
  'zones.mapph': 'Interactieve kaart van beschikbare zones',
  'map.choose': 'Deze locatie kiezen',
  'zones.none': 'Momenteel geen gepubliceerde locatie. Wij bestuderen vestigingen in heel België — vertel ons de uwe.', 'zones.note': 'Uw gemeente staat niet in de lijst? Ze is misschien beschikbaar. Laten we praten.',
  'zones.spots': 'Beschikbare locaties',
  'contact.eyebrow': 'Contact', 'contact.title': 'Laten we over uw project praten',
  'contact.lede': 'Contacteer ons en we nemen zo snel mogelijk contact op om een gedetailleerde presentatie te organiseren.',
  'contact.email': 'E-mail', 'contact.phone': 'Telefoon',
  'form.firstname': 'Voornaam', 'form.lastname': 'Naam', 'form.email': 'E-mail', 'form.phone': 'Telefoon',
  'form.message': 'Bericht', 'form.submit': 'Mijn aanvraag versturen', 'form.sending': 'Versturen…',
  'form.zone': 'Gewenste locatie', 'form.zone.ph': 'Kies een locatie…', 'form.zone.group': 'Beschikbare locaties',
  'form.zone.own': 'De locatie van mijn keuze', 'form.zone.own.s': 'Vertel ons welke gemeente u interesseert', 'zones.toute': 'De hele provincie', 'zones.autres': 'Andere locaties', 'zones.region': 'Het hele gewest', 'form.zone.wish': 'Uw gemeente of wijk', 'form.zone.wishph': 'Bv. : Waterloo, Ukkel, Namen…',
  'form.note': 'Vrijblijvend. Uw gegevens blijven vertrouwelijk en worden nooit verkocht.', 'form.privacy': 'Meer weten',
  'footer.tag': 'Belgisch bakkerijmerk (zoet & hartig) sinds 2004, in franchise sinds 2021. Een 100 % intern beheerste productie.',
  'footer.cta': 'Ontvang onze volledige franchisebrochure, met cijfers, modelcontract en gedetailleerd traject.',
  'footer.brochure': 'Download onze brochure',
  'footer.copy': "© 2026 L'Atelier By — Alle rechten voorbehouden.", 'footer.mentions': 'Wettelijke vermeldingen', 'footer.privacy': 'Privacy', 'footer.terms': 'Voorwaarden',
  'modal.eyebrow': 'Bedankt', 'modal.title': 'Uw aanvraag is goed ontvangen.',
  'modal.body': 'We nemen zo snel mogelijk contact met u op om een gedetailleerde presentatie van de franchise te organiseren.',
  'modal.close': 'Sluiten',
  'map.open': 'Open winkel', 'map.soon': 'Binnenkort open', 'map.search': 'Gezochte locatie',
  'shops.since': 'sinds',
  'prov.bf': 'Vlaams-Brabant', 'prov.bw': 'Waals-Brabant', 'prov.hainaut': 'Henegouwen', 'prov.namur': 'Namen',
  'form.email.ph': 'u@voorbeeld.be', 'form.message.ph': 'Uw project, uw regio, uw vragen…',
  'modal.created': 'Uw kandidatenruimte is aangemaakt',
  'modal.createdBody.a': 'Uw inloggegevens werden zonet verstuurd naar ', 'modal.createdBody.b': '. Kijk ook even in uw ongewenste e-mails.',
  'modal.portal': 'Naar mijn kandidatenruimte',
  'modal.existing.a': 'Er bestaat al een kandidatenruimte voor dit e-mailadres — ', 'modal.existing.link': 'log in',
  'modal.pending': 'Uw aanvraag is geregistreerd. Ons team bezorgt u zo snel mogelijk per e-mail uw toegang tot de kandidatenruimte.',
  'aria.close': 'Sluiten', 'aria.menu': 'Menu', 'aria.lang': 'Taal',
  'br.back': 'Terug naar de site', 'br.print': 'Afdrukken / opslaan als PDF', 'br.title': "Franchisebrochure — L'Atelier By",
  // Les deux formules : franchise · huur-uitbating (springplanktraject), 16/12/2026
  'nav.formules': 'De formules',
  'fo.kick': 'Franchise · België', 'fo.h1a': 'Open uw eigen', 'fo.h1b': 'bakkerij.', 'fo.script': 'Met of zonder krediet.',
  'fo.lead': "Twee formules om bij L'Atelier By aan te sluiten. Hetzelfde concept, dezelfde opleiding, dezelfde begeleiding: alleen de manier waarop u start, verschilt.",
  'fo.tabs.aria': 'De twee formules',
  'fo.tab1': 'Franchise', 'fo.tab1.sub': 'Met een bankkrediet: de winkel is van u vanaf de opening.', 'fo.tab1.badge': 'Vanaf {m}',
  'fo.tab2': 'Huur-uitbating', 'fo.tab2.sub': 'Zonder investeringskrediet: u baat de winkel uit en kunt hem vanaf het 3e jaar overkopen.', 'fo.tab2.badge': 'Zonder krediet',
  'fo.f.kick': 'De franchise', 'fo.f.h2': 'Eigenaar vanaf de eerste dag.',
  'fo.f.p': 'U richt uw vennootschap op, u brengt een deel van de financiering in en de bank doet de rest. Wij zoeken de locatie, wij leiden u op en wij blijven aan uw zijde na de opening.',
  'fo.f.s1q': 'Vooraf', 'fo.f.s1w': 'Het project en de financiering', 'fo.f.s1d': 'Studie van de locatie, financieel plan, begeleiding bij de bank.',
  'fo.f.s2q': 'Zes weken', 'fo.f.s2w': 'De opleiding', 'fo.f.s2d': 'Het vak en het beheer. Ervaring in een bakkerij is niet nodig.',
  'fo.f.s3q': 'Vanaf de opening', 'fo.f.s3w': 'Uw bakkerij', 'fo.f.s3d': 'Een openingsbegeleider ter plaatse bij de lancering, daarna een permanente opvolging.',
  'fo.fig.apport': 'Inbreng', 'fo.f.apport': 'Vanaf {m}', 'fo.f.apport.s': 'Met ons systeem van achtergestelde lening*.',
  'fo.fig.magasin': 'De winkel', 'fo.fig.avous': 'Van u', 'fo.f.magasin.s': 'Vanaf de opening.',
  'fo.fig.salaire': 'Uw loon', 'fo.fig.salaire.v': '{m} bruto', 'fo.f.salaire.v': 'Vrij', 'fo.f.salaire.s': 'U bepaalt het zelf.',
  'fo.fig.benef': 'Daarbovenop, de winst', 'fo.fig.benef.v': '8 tot 12 %', 'fo.fig.benef.s': 'van uw omzet, doorgaans.', 'fo.f.remu': 'Voor de verloning', 'fo.f.remu.v': '25 %', 'fo.f.remu.s': 'van uw omzet, voor het personeel en de zaakvoerder.',
  'fo.f.cta': 'Het franchisedossier ontvangen', 'fo.comparer': 'Vergelijken', 'fo.f.note': '* onder voorwaarden, afhankelijk van uw dossier.',
  'fo.l.kick': 'Het springplanktraject', 'fo.l.h2': 'Zonder krediet, en toch uw eigen zaak.',
  'fo.l.p': 'Het netwerk zoekt en financiert uw winkel, zonder investeringskrediet op uw naam. U baat hem uit met uw eigen vennootschap en daarna koopt u hem over.',
  'fo.l.s1q': 'Vooraf', 'fo.l.s1w': 'Het netwerk financiert', 'fo.l.s1d': 'De winkel, de werken en het materiaal. U brengt {m} in, zonder investeringskrediet.',
  'fo.l.s2q': 'Jaar 1 tot 3', 'fo.l.s2w': 'U baat uit en u spaart', 'fo.l.s2d': 'In huur-uitbating. Elke week zet u geld opzij op een geblokkeerde rekening op uw naam.',
  'fo.l.s3q': 'Vanaf het 3e jaar', 'fo.l.s3w': 'U kunt hem overkopen', 'fo.l.s3d': 'Tegen een vooraf bepaalde prijs.',
  'fo.l.apport.s': 'Zonder investeringskrediet.', 'fo.l.magasin.v': 'Overname mogelijk', 'fo.l.magasin.s': 'Tegen een vaste prijs, vanaf het 3e jaar.', 'fo.l.salaire.s': 'Minstens, vanaf de eerste maand.',
  'fo.l.cta': 'Het springplankdossier ontvangen', 'fo.l.note': 'De contracten en het PID zijn bindend.',
  'fo.c.kick': 'Vergelijken', 'fo.c.h2': 'Twee manieren om te starten.',
  'fo.c.lead': 'Het vak, de opleiding en de begeleiding zijn dezelfde. Wat verschilt: het investeringskrediet, en het moment waarop de winkel van u wordt.',
  'fo.c.avec': 'Met bankkrediet', 'fo.c.sans': 'Zonder investeringskrediet',
  'fo.c.apport': 'Inbreng bij de start', 'fo.c.apport.f': '<b>Vanaf {m}</b> met ons systeem van achtergestelde lening', 'fo.c.apport.l': '<b>{m}</b>, zonder investeringskrediet',
  'fo.c.avous': 'De winkel is van u', 'fo.c.avous.f': 'Vanaf de opening', 'fo.c.avous.l': 'Overname mogelijk vanaf het 3e jaar, tegen een vooraf bepaalde prijs',
  'fo.c.finance': 'Wie financiert de winkel', 'fo.c.finance.f': 'U, met de bank', 'fo.c.finance.l': 'Het netwerk, daarna kunt u hem overkopen',
  'fo.c.construit': 'De overname', 'fo.c.construit.f': 'Geen: de winkel is al van u', 'fo.c.construit.l': 'Niet verplicht: voorbereid door drie jaar lang elke week te sparen, daarna gefinancierd over zes jaar met een bankkrediet',
  'fo.c.salaire': 'Uw loon', 'fo.c.salaire.f': '<b>Vrij</b>: u bepaalt het zelf', 'fo.c.salaire.l': '<b>{m} bruto</b> minstens per maand, vanaf de eerste maand',
  'fo.c.benef': 'Wat u toekomt', 'fo.c.benef.f': '<b>25 %</b> van uw omzet beschikbaar voor de verloning (personeel en zaakvoerder)', 'fo.c.benef.l': 'De winst: doorgaans <b>8 tot 12 %</b> van uw omzet',
  'fo.c.suivi': 'Opleiding en opvolging', 'fo.c.suivi.v': 'Zes weken opleiding, openingsbegeleider bij de lancering, permanente opvolging',
  'fo.c.qui': 'Voor wie', 'fo.c.qui.f': 'U hebt een inbreng, de bank volgt u en u wilt meteen uw eigen zaak', 'fo.c.qui.l': 'U hebt een inbreng, maar geen investeringskrediet',
  'fo.c.choix': 'Welke past bij u?', 'fo.c.choix.s': 'Laat het ons weten in het formulier: wij sturen u het dossier van de juiste formule.',
  'fo.indecis': 'Ik weet het nog niet', 'fo.dossier': 'Het dossier ontvangen', 'fo.dossier.court': 'Het dossier', 'fo.form.label': 'Gewenste formule',
}

/** English — every key of NL, plus the same additions. */
export const EN: Record<string, string> = {
  'nav.reseau': 'Our network', 'nav.offre': 'Our offer', 'nav.videos': 'Videos', 'nav.chiffres': 'Key figures',
  'nav.equipe': 'The team', 'nav.parcours': 'The journey', 'nav.profil': 'Profile', 'nav.zones': 'Locations', 'nav.contact': 'Contact',
  'cta': 'Sign in', 'cta.contact': 'Contact us', 'cta.line1': 'Want to know more about our model?', 'cta.line2': 'Ready to start your journey?',
  'hero.kicker': 'Belgium · since 2004',
  'hero.title.a': 'Join the franchise network of', 'hero.title.b': 'Atelier By',
  'hero.lede': 'A Belgian sweet & savoury bakery brand founded in 2004, franchising since 2021 — and open to you without any bakery experience.',
  'hero.hook': 'Start your own shop with a contribution from €15,000', 'hero.hooknote': '*subject to conditions, depending on your application',
  'hero.discover': 'Discover the offer',
  'reseau.eyebrow': 'Our network', 'reseau.title': '4 shops in Wallonia and Brabant',
  'reseau.lede': 'From Halle to Sombreffe, our shops are supplied every day by our production workshops: a central workshop and several producing franchisees. A regional network, with production fully managed in-house.',
  'reseau.prodname': 'Our production workshops', 'reseau.prod': 'Central workshop + producing franchisees',
  'reseau.key': '“A proven, replicable model, with production 100% managed in-house.”',
  'offre.eyebrow': 'What we offer', 'offre.title': 'Complete support, from first contact to opening day',
  'offre.lede': 'Everything you need to launch and run your shop — production, tools, financing and people.',
  'offre.c1t': '100% in-house production', 'offre.c1b': 'Premium, artisanal and exclusive products, prepared and delivered by the franchisor. You sell, we produce.',
  'offre.c2t': 'Real-time management tool', 'offre.c2b': 'Franchise Buddy: daily financial steering, food cost and scheduling, at a glance.',
  'offre.c3t': 'End-to-end support', 'offre.c3b': 'A dedicated contact, from the first conversation to opening day — and beyond.',
  'offre.c4label': 'Easier financing', 'offre.c4t': 'Start with a contribution from €15,000',
  'offre.c4b': 'Thanks to subordinated loans granted by the franchisor, the initial contribution can go down to €15,000 — subject to conditions, depending on your application (standard contribution: €100,000).',
  'offre.c5t': 'Shared marketing', 'offre.c5b': 'A strong brand and national campaigns, with the opportunity to communicate locally.',
  'offre.c6t': 'Expert location study', 'offre.c6b': 'Location analysis by Geoconsulting, in line with the Laruelle law and the DIP.',
  'offre.c7t': 'Ethical and transparent contract', 'offre.c7b': 'In line with the Belgian and European Franchise Federations.',
  'offre.c8t': 'Marketing support from quality agencies', 'offre.c8b': 'Marketing support provided by recognised partner agencies, for the benefit of your shop.',
  'photos.eyebrow': 'In pictures', 'photos.title': 'Life in the network, up close',
  'photos.lede': 'Shops, window displays and craftsmanship: a glimpse of everyday life. The carousel scrolls on its own — use the arrows, or swipe on mobile.',
  'photos.prev': 'Previous photo', 'photos.next': 'Next photo', 'photos.auto': 'Scrolls automatically · pauses on hover',
  'videos.eyebrow': 'On video', 'videos.title': 'The network, told by those who live it',
  'videos.lede': 'A day in the shop, franchisee journeys, behind the scenes of production.',
  'videos.soon': 'Coming soon', 'videos.prev': 'Previous video', 'videos.next': 'Next video',
  'temoin.eyebrow': 'They did it',
  'equipe.quote': '“I was supported every step of the way. I am not a baker, and yet I opened my shop with peace of mind.”',
  'equipe.qrole': 'Franchisee in Sombreffe',
  'chiffres.eyebrow': 'Key figures', 'chiffres.title': 'A proven model',
  'chiffres.n1': 'royalties', 'chiffres.n2': 'entry fee, for both options', 'chiffres.n3': 'contract term', 'chiffres.n4': 'to start your shop*',
  'chiffres.note': '*thanks to our subordinated loan scheme, subject to conditions and depending on your application (standard contribution: €100,000).',
  'equipe.eyebrow': 'The team', 'equipe.title': 'Real people behind every step',
  'equipe.lede': 'From management to production, a team that supports you at every moment of your project.',
  'equipe.g1': 'Our team', 'equipe.g2': 'The consultants',
  'equipe.r1': 'Strategy', 'equipe.r2': 'Recruitment', 'equipe.r3': 'Operations',
  'equipe.c1': 'Training', 'equipe.c2': 'Product', 'equipe.c3': 'Social media',
  'parcours.eyebrow': 'The launch journey', 'parcours.title': 'Ten steps, from discovery to opening day',
  'parcours.lede': 'A clear, well-marked path — you always know where you stand and what comes next.',
  'parcours.s1': 'Getting to know each other', 'parcours.s1b': 'A first conversation to get acquainted and check that our visions match.',
  'parcours.s2': 'Immersion day', 'parcours.s2b': 'A day in the shop to experience the job from the inside.',
  'parcours.s3': 'In-depth analysis', 'parcours.s3b': 'A study of your profile, your project and your financing plan.',
  'parcours.s4': 'Handover of the D.I.P.', 'parcours.s4b': 'You receive the Pre-contractual Information Document, followed by a mandatory one-month reflection period before any signature.',
  'parcours.s5': 'Finding and analysing the location', 'parcours.s5b': 'Location study by our experts (Geoconsulting), in line with the legal framework.',
  'parcours.s6': 'Signing the franchise contract', 'parcours.s6b': 'An ethical and transparent contract, in line with the DIP and the Laruelle law.',
  'parcours.s7': 'Training and planning', 'parcours.s7b': 'You learn the trade and how to run the business; we prepare the opening together.',
  'parcours.s8': 'Fitting out the shop', 'parcours.s8b': 'Fit-out to the brand standards, turnkey.',
  'parcours.s9': 'Pre-opening test', 'parcours.s9b': 'A dress rehearsal to fine-tune the team and the processes.',
  'parcours.s10': 'Supported opening', 'parcours.s10b': 'On opening day we are by your side — and we stay there afterwards.',
  'profil.eyebrow': 'Profile we are looking for', 'profil.title': 'What if it were you?',
  'profil.lede': "Above all, we are looking for personalities. Here is what really matters to succeed with L'Atelier By.",
  'profil.hl': 'Good news', 'profil.hlbody': 'No bakery training is needed — we train you. Not being a baker is even an advantage.',
  'profil.p1': 'Motivated and outgoing', 'profil.p2': 'Independent', 'profil.p3': 'Committed to an inspiring project',
  'profil.p4': 'Hard-working', 'profil.p5': 'Attentive to detail and hygiene standards', 'profil.p6': 'Able to manage a small team',
  'profil.p7': 'Sales experience', 'profil.p7t': 'Asset', 'profil.p8': 'Business management certificate', 'profil.p8t': 'Required',
  'zones.eyebrow': 'Location opportunities', 'zones.title': 'Locations available all over Belgium',
  'zones.lede': 'We study locations throughout Wallonia, Brabant and Flanders. Here are the locations open today — tell us yours.',
  'zones.mapph': 'Interactive map of available areas',
  'map.choose': 'Choose this location',
  'zones.none': 'No location published at the moment. We study locations all over Belgium — tell us yours.', 'zones.note': 'Your town is not on the list? It may still be available. Let’s talk.',
  'zones.spots': 'Available locations',
  'contact.eyebrow': 'Contact', 'contact.title': 'Let’s talk about your project',
  'contact.lede': 'Get in touch and we will get back to you as soon as possible to arrange a detailed presentation.',
  'contact.email': 'E-mail', 'contact.phone': 'Phone',
  'form.firstname': 'First name', 'form.lastname': 'Last name', 'form.email': 'E-mail', 'form.phone': 'Phone',
  'form.message': 'Message', 'form.submit': 'Send my request', 'form.sending': 'Sending…',
  'form.zone': 'Preferred location', 'form.zone.ph': 'Choose a location…', 'form.zone.group': 'Available locations',
  'form.zone.own': 'A location of my choice', 'form.zone.own.s': 'Tell us which town interests you', 'zones.toute': 'The whole province', 'zones.autres': 'Other locations', 'zones.region': 'The whole region', 'form.zone.wish': 'Your town or district', 'form.zone.wishph': 'E.g. Waterloo, Uccle, Namur…',
  'form.note': 'No commitment. Your data remains confidential and is never sold.', 'form.privacy': 'Learn more',
  'footer.tag': 'A Belgian sweet & savoury bakery brand since 2004, franchising since 2021. Production 100% managed in-house.',
  'footer.cta': 'Get our complete franchise brochure, with figures, a model contract and the detailed journey.',
  'footer.brochure': 'Download our brochure',
  'footer.copy': "© 2026 L'Atelier By — All rights reserved.", 'footer.mentions': 'Legal notice', 'footer.privacy': 'Privacy', 'footer.terms': 'Terms',
  'modal.eyebrow': 'Thank you', 'modal.title': 'We have received your request.',
  'modal.body': 'We will get back to you as soon as possible to arrange a detailed presentation of the franchise.',
  'modal.close': 'Close',
  'map.open': 'Open shop', 'map.soon': 'Opening soon', 'map.search': 'Location wanted',
  'shops.since': 'since',
  'prov.bf': 'Flemish Brabant', 'prov.bw': 'Walloon Brabant', 'prov.hainaut': 'Hainaut', 'prov.namur': 'Namur',
  'form.email.ph': 'you@example.com', 'form.message.ph': 'Your project, your area, your questions…',
  'modal.created': 'Your candidate area has been created',
  'modal.createdBody.a': 'Your login details have just been sent to ', 'modal.createdBody.b': '. Remember to check your spam folder.',
  'modal.portal': 'Go to my candidate area',
  'modal.existing.a': 'A candidate area already exists for this e-mail address — ', 'modal.existing.link': 'sign in',
  'modal.pending': 'Your request has been recorded. Our team will send you your access to the candidate area by e-mail as soon as possible.',
  'aria.close': 'Close', 'aria.menu': 'Menu', 'aria.lang': 'Language',
  'br.back': 'Back to the website', 'br.print': 'Print / Save as PDF', 'br.title': "Franchise brochure — L'Atelier By",
  // The two options: franchise · lease management (springboard path), 16/12/2026
  'nav.formules': 'The options',
  'fo.kick': 'Franchise · Belgium', 'fo.h1a': 'Open your own', 'fo.h1b': 'bakery.', 'fo.script': 'With a loan, or without.',
  'fo.lead': "Two ways to join L'Atelier By. The same concept, the same training, the same support: only the way you start is different.",
  'fo.tabs.aria': 'The two options',
  'fo.tab1': 'Franchise', 'fo.tab1.sub': 'With a bank loan: the shop is yours from opening day.', 'fo.tab1.badge': 'From {m}',
  'fo.tab2': 'Lease management', 'fo.tab2.sub': 'No investment loan: you run the shop and can buy it from year 3.', 'fo.tab2.badge': 'No loan',
  'fo.f.kick': 'The franchise', 'fo.f.h2': 'An owner from day one.',
  'fo.f.p': 'You set up your company, you contribute part of the funding and the bank does the rest. We find the location, we train you and we stay by your side after the opening.',
  'fo.f.s1q': 'Before', 'fo.f.s1w': 'The project and the funding', 'fo.f.s1d': 'Location study, financial plan, support with the bank.',
  'fo.f.s2q': 'Six weeks', 'fo.f.s2w': 'The training', 'fo.f.s2d': 'The trade and the management. No bakery experience is required.',
  'fo.f.s3q': 'From opening day', 'fo.f.s3w': 'Your bakery', 'fo.f.s3d': 'An opening supervisor on site for the launch, then ongoing support.',
  'fo.fig.apport': 'Capital', 'fo.f.apport': 'From {m}', 'fo.f.apport.s': 'With our subordinated loan scheme*.',
  'fo.fig.magasin': 'The shop', 'fo.fig.avous': 'Yours', 'fo.f.magasin.s': 'From opening day.',
  'fo.fig.salaire': 'Your salary', 'fo.fig.salaire.v': '{m} gross', 'fo.f.salaire.v': 'Your choice', 'fo.f.salaire.s': 'You set it yourself.',
  'fo.fig.benef': 'On top, the profit', 'fo.fig.benef.v': '8 to 12%', 'fo.fig.benef.s': 'of your turnover, as a rule.', 'fo.f.remu': 'For pay', 'fo.f.remu.v': '25%', 'fo.f.remu.s': 'of your turnover, for staff and manager.',
  'fo.f.cta': 'Get the franchise pack', 'fo.comparer': 'Compare', 'fo.f.note': '* subject to conditions, depending on your file.',
  'fo.l.kick': 'The springboard path', 'fo.l.h2': 'No loan, and still your own shop.',
  'fo.l.p': 'The network finds and funds your shop, with no investment loan in your name. You run it through your own company, then you buy it.',
  'fo.l.s1q': 'Before', 'fo.l.s1w': 'The network pays', 'fo.l.s1d': 'The shop, the works and the equipment. You put in {m}, with no investment loan.',
  'fo.l.s2q': 'Years 1 to 3', 'fo.l.s2w': 'You run the shop and you save', 'fo.l.s2d': 'Under lease management. Every week you put money aside in a blocked account in your name.',
  'fo.l.s3q': 'From year 3', 'fo.l.s3w': 'You can buy it', 'fo.l.s3d': 'At a price set in advance.',
  'fo.l.apport.s': 'No investment loan.', 'fo.l.magasin.v': 'Buy-out possible', 'fo.l.magasin.s': 'At a set price, from year 3.', 'fo.l.salaire.s': 'At least, from the first month.',
  'fo.l.cta': 'Get the springboard pack', 'fo.l.note': 'The contracts and the disclosure document (DIP) prevail.',
  'fo.c.kick': 'Compare', 'fo.c.h2': 'Two ways to start.',
  'fo.c.lead': 'The trade, the training and the support are the same. What changes: the investment loan, and when the shop becomes yours.',
  'fo.c.avec': 'With a bank loan', 'fo.c.sans': 'No investment loan',
  'fo.c.apport': 'Capital at the start', 'fo.c.apport.f': '<b>From {m}</b> with our subordinated loan scheme', 'fo.c.apport.l': '<b>{m}</b>, with no investment loan',
  'fo.c.avous': 'The shop is yours', 'fo.c.avous.f': 'From opening day', 'fo.c.avous.l': 'Buy-out possible from year 3, at a price set in advance',
  'fo.c.finance': 'Who funds the shop', 'fo.c.finance.f': 'You, with the bank', 'fo.c.finance.l': 'The network, then you can buy it',
  'fo.c.construit': 'The buy-out', 'fo.c.construit.f': 'None: the shop is already yours', 'fo.c.construit.l': 'Optional: prepared by saving every week for three years, then financed over six years by a bank loan',
  'fo.c.salaire': 'Your salary', 'fo.c.salaire.f': '<b>Your choice</b>: you set it yourself', 'fo.c.salaire.l': '<b>{m} gross</b> at least per month, from the first month',
  'fo.c.benef': 'What you get', 'fo.c.benef.f': '<b>25%</b> of your turnover available for pay (staff and manager)', 'fo.c.benef.l': 'The profit: as a rule <b>8 to 12%</b> of your turnover',
  'fo.c.suivi': 'Training and support', 'fo.c.suivi.v': 'Six weeks of training, opening supervisor at launch, ongoing support',
  'fo.c.qui': 'For whom', 'fo.c.qui.f': 'You have capital, the bank backs you and you want your own shop right away', 'fo.c.qui.l': 'You have capital, but no investment loan',
  'fo.c.choix': 'Which one sounds like you?', 'fo.c.choix.s': "Tell us in the form: we'll send you the pack for the right option.",
  'fo.indecis': "I don't know yet", 'fo.dossier': 'Get the pack', 'fo.dossier.court': 'The pack', 'fo.form.label': 'Preferred option',
}

const DICTS: Record<Exclude<Lang, 'fr'>, Record<string, string>> = { nl: NL, en: EN }

/** Le texte d'une clé dans la langue voulue ; le français fourni à défaut. */
export function tr(lang: Lang, key: string, fr: string): string {
  return lang === 'fr' ? fr : DICTS[lang][key] ?? fr
}

/** Contenu saisi dans le CRM : la version de la langue voulue, sinon le français. */
export function pick(lang: Lang, fr: string, nl?: string | null, en?: string | null): string {
  if (lang === 'nl') return nl || fr
  if (lang === 'en') return en || fr
  return fr
}

/**
 * Langue du visiteur, ramenée à ce que nous savons parler : `navigator.languages`
 * (ordre de préférence réel), néerlandais → nl, anglais → en, le reste en
 * français. L'adresse IP donnerait le pays, pas la langue — à Bruxelles elle se
 * tromperait une fois sur deux.
 */
export function detectLang(): Lang {
  try {
    const list = (navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language]) || []
    for (const raw of list) {
      const code = String(raw || '').toLowerCase()
      if (code.startsWith('nl')) return 'nl'
      if (code.startsWith('fr')) return 'fr'
      if (code.startsWith('en')) return 'en'
    }
  } catch { /* navigateur muet : français */ }
  return 'fr'
}

/* Choix mémorisé sur l'appareil. Même clé que l'espace candidat : la langue
 * choisie ici suit le visiteur jusqu'à son écran de connexion. Le stockage
 * peut être refusé (navigation privée) : tout est entouré de try/catch. */
const STORE_KEY = 'atelierby.lang'

export function rememberedLang(): Lang | null {
  try {
    const v = window.localStorage.getItem(STORE_KEY)
    return v === 'fr' || v === 'nl' || v === 'en' ? v : null
  } catch { return null }
}

export function rememberLang(lang: Lang): void {
  try { window.localStorage.setItem(STORE_KEY, lang) } catch { /* stockage refusé : la page vit sans */ }
}
