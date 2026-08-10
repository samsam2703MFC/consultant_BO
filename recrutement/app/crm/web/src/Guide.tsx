import { useMemo, useState } from 'react'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

type Entry = { q: string; a: string; where?: string; kw?: string }
type Group = { icon: string; title: string; view?: string; intro?: string; items: Entry[] }

/** Base de connaissance — « comment fonctionne le CRM », interrogeable. */
const GUIDE: Group[] = [
  {
    icon: '🏠', title: 'Accueil (cockpit)', view: 'accueil',
    intro: "Votre tableau de bord d'ouverture : ce qu'il faut faire aujourd'hui, en un coup d'œil.",
    items: [
      { q: "À quoi sert la page d'accueil ?", a: "Elle regroupe les rendez-vous du jour, les actions requises (candidats en attente, blocages, sans e-mail), les messages non lus et les chiffres clés. C'est le point de départ chaque matin.", where: 'Onglet Accueil' },
      { q: 'Comment chercher une fonction ou un candidat rapidement ?', a: "Utilisez la barre de recherche globale en haut : elle cherche dans les candidats, les e-mails, les documents et les modèles. Tapez un nom, un objet, un mot.", where: 'Barre supérieure', kw: 'recherche globale search trouver' },
    ],
  },
  {
    icon: '👤', title: 'Candidats & parcours', view: 'candidates',
    intro: "Le pipeline : chaque candidat avance d'étape en étape jusqu'à la signature.",
    items: [
      { q: 'Comment fonctionne le parcours (pipeline) ?', a: "Chaque candidat a une étape courante. Vous le faites avancer en validant l'étape ; le CRM peut alors envoyer automatiquement l'e-mail correspondant et proposer un rendez-vous.", where: 'Onglet Candidats', kw: 'pipeline etape stage colonnes' },
      { q: 'Comment voir toute la fiche d’un candidat ?', a: "Cliquez sur l'avatar (ou le nom) du candidat : sa fiche complète s'ouvre avec des onglets (informations, financement, expérience…) reprises du portail.", where: 'Carte candidat → avatar', kw: 'fiche profil onglets donnees portail' },
      { q: 'Comment clôturer / abandonner un candidat ?', a: "Bouton de clôture sur la fiche : vous choisissez un motif d'abandon dans la liste déroulante et une note. Le candidat est archivé et le motif alimente les statistiques.", where: 'Fiche candidat → Clôturer', kw: 'abandon perdu cloture motif archiver' },
    ],
  },
  {
    icon: '✉️', title: 'Étapes & e-mails au candidat',
    intro: "À chaque passage d'étape, un e-mail personnalisé peut partir automatiquement.",
    items: [
      { q: 'Comment envoyer un e-mail à une étape ?', a: "Validez l'étape : si un modèle d'e-mail y est associé et que l'e-mail est configuré, un aperçu s'affiche. Vous vérifiez, puis vous envoyez.", where: 'Fiche candidat → valider l’étape', kw: 'e-mail etape envoi automatique modele' },
      { q: 'Que sont les variables { … } dans les e-mails ?', a: "Des champs remplis automatiquement : {nom}, {zone}, {email_recruteur}, {representant}… Le CRM les remplace par les vraies valeurs du candidat au moment de l'envoi.", kw: 'variables fusion accolades personnalisation' },
      { q: 'Puis-je voir l’e-mail avant qu’il parte ?', a: "Oui : un aperçu s'affiche avant l'envoi. Une bascule « Rendu / Texte » montre l'e-mail habillé de la charte, tel que le candidat le recevra.", kw: 'apercu previsualiser rendu avant envoi' },
      { q: 'Comment joindre des PDF à un e-mail d’étape ?', a: "Les annexes PDF fixes de l'étape sont jointes automatiquement, ainsi que les PDF de préparation de l'étape suivante.", where: 'Paramètres → Étapes / annexes', kw: 'annexes pieces jointes pdf preparation' },
    ],
  },
  {
    icon: '📄', title: 'Documents & modèles', view: 'documents',
    intro: "Créez des modèles réutilisables, générez le document d'un candidat, classez tout dans le Lexique.",
    items: [
      { q: 'Comment créer un modèle de document ?', a: "Onglet Documents → Modèles → Nouveau modèle. Écrivez le texte avec des variables entre accolades, choisissez un Type (classeur), et éventuellement rattachez-le à une étape.", where: 'Documents → Modèles', kw: 'modele template creer contrat attestation' },
      { q: 'Comment générer un document pour un candidat ?', a: "Bouton Générer : choisissez le prospect, les variables se remplissent seules, l'aperçu s'affiche en grand (ajuster largeur / page entière). Puis « Générer & classer » ou export PDF.", where: 'Documents → Générer', kw: 'generer document pdf apercu fit' },
      { q: 'C’est quoi le « Type (Lexique) » ?', a: "Le classeur où sont rangés les documents générés (ex. Contrats). Il sert à filtrer et retrouver. Vous pouvez en créer un à la volée avec « ＋ Créer un type… ».", kw: 'type lexique classer categorie' },
      { q: 'Où se règle le design (logo, marges) des documents ?', a: "Dans Paramètres → Mise en page des documents : c'est le « papier à en-tête » commun. Les modèles ne contiennent que le texte ; la mise en page s'applique à la génération et au PDF.", where: 'Paramètres → Mise en page des documents', kw: 'design charte gabarit en-tete logo css' },
      { q: 'Comment faire signer un document (DocuSign) ?', a: "Depuis un document généré, l'envoi à la signature électronique se fait en un clic si DocuSign est configuré dans les Paramètres.", kw: 'signature docusign electronique signer' },
    ],
  },
  {
    icon: '💬', title: 'Messagerie', view: 'messagerie',
    intro: "Tous les e-mails, envoyés et reçus, réunis et reliés aux candidats.",
    items: [
      { q: 'Comment recevoir les réponses des candidats ?', a: "Activez la réception IMAP dans les Paramètres (elle réutilise les identifiants e-mail). Les réponses apparaissent dans la Messagerie, reliées au candidat.", where: 'Paramètres → E-mail (IMAP)', kw: 'imap reception reponses relever' },
      { q: 'À quoi servent les dossiers et étiquettes ?', a: "Les e-mails se classent par Étape et par étiquette. Vous pouvez tagguer un e-mail et filtrer par dossier pour vous y retrouver.", kw: 'dossiers etiquettes tags classer filtrer' },
      { q: 'Comment savoir s’il y a un e-mail non lu ?', a: "L'icône Messagerie passe en apricot quand un e-mail reçu n'est pas lu.", kw: 'non lu notification apricot pastille' },
      { q: 'Puis-je supprimer un e-mail ?', a: "On ne supprime pas : on masque. L'e-mail sort de la vue mais reste conservé.", kw: 'supprimer masquer cacher archive' },
    ],
  },
  {
    icon: '📅', title: 'Rendez-vous & Google Agenda', view: 'rendezvous',
    intro: "Prenez les RDV, envoyez l'invitation au candidat, synchronisez votre agenda Google.",
    items: [
      { q: 'Comment prendre un rendez-vous ?', a: "Onglet Rendez-vous (ou depuis une étape qui en demande un). Choisissez la date, la durée, le lieu et l'étape suivante. Le candidat reçoit une invitation .ics.", where: 'Onglet Rendez-vous', kw: 'rdv rendez-vous prise agenda ics invitation' },
      { q: 'Comment connecter Google Agenda ?', a: "Paramètres → Google — Agenda & adresses : collez le compte de service, l'ID de l'agenda, et testez la connexion. Vous pouvez aussi copier les RDV dans un 2e agenda.", where: 'Paramètres → Google', kw: 'google agenda calendar compte service connexion' },
      { q: 'Une couleur différente par candidat, c’est possible ?', a: "Oui : dans les Paramètres Google, associez une couleur à chaque candidat ; les événements Google prennent cette couleur.", kw: 'couleur candidat colorId agenda' },
      { q: 'Comment gérer les lieux de rendez-vous ?', a: "Les lieux (Centrale, Magasin Pilote, Franchisé…) se définissent avec un nom + une adresse. Avec une clé Google Maps, l'adresse se complète automatiquement en tapant.", where: 'Paramètres → Google → Lieux', kw: 'lieux adresse places autocompletion maps centrale pilote franchise' },
      { q: 'Les candidats reçoivent-ils un rappel ?', a: "Oui : un rappel automatique part la veille (J-1) pour les rendez-vous à venir.", kw: 'rappel reminder j-1 veille automatique' },
    ],
  },
  {
    icon: '🏬', title: 'Emplacements', view: 'emplacements',
    intro: "Les opportunités / points de vente présentés aux candidats sur le portail.",
    items: [
      { q: 'Comment gérer les emplacements ?', a: "Onglet Emplacements : liste et fiche (drawer) avec photo. Vous pouvez archiver un emplacement pour le retirer du portail sans le supprimer.", where: 'Onglet Emplacements', kw: 'emplacements opportunites points vente photo archiver portail' },
    ],
  },
  {
    icon: '🏗️', title: 'Implantations', view: 'implantations',
    intro: "Le dossier financier et technique d'un point de vente : identification, adresse, surfaces, bail, plan de CA.",
    items: [
      { q: 'Comment est structuré un dossier d’implantation ?', a: "Cinq sections en accordéon (Identification, Adresse & zone de chalandise, Surfaces, Bail & occupation, Plan de CA), chacune avec un badge « rempli x/y ». La barre en tête d'écran donne la complétude globale du dossier.", where: 'Paramètres → Localisation', kw: 'implantation dossier sections accordeon complete' },
      { q: 'Que veulent dire Budget, Apport, Endettement, Plafond ?', a: "Budget reconstitué = coût total du projet, calculé depuis les postes du dossier. Apport exigé = la part que le candidat finance sur fonds propres. Endettement = la part financée par emprunt, en % du budget — à comparer au Plafond fixé par le réseau (réglé dans le Référentiel). Le détail est aussi accessible via le bouton « i » à côté de « Le dossier en un œil ».", where: 'Implantations → Le dossier en un œil', kw: 'budget apport endettement plafond financement jargon' },
      { q: 'Où se réglent les valeurs communes à toutes les implantations ?', a: "Dans le Référentiel réseau (verrouillé, accessible depuis le raccourci en bas de la synthèse) : il fixe les règles partagées, pour ne pas les ressaisir dossier par dossier.", where: 'Implantations → Référentiel réseau', kw: 'referentiel reseau verrouille commun' },
    ],
  },
  {
    icon: '📊', title: 'Analyse', view: 'analyse',
    intro: "Les indicateurs de recrutement.",
    items: [
      { q: 'Que montre le tableau d’analyse ?', a: "Les leads par emplacement, les clôtures par étape, les motifs d'abandon et les coûts de recrutement. De quoi piloter le tunnel.", where: 'Onglet Analyse', kw: 'analyse statistiques dashboard leads clotures motifs couts' },
    ],
  },
  {
    icon: '⚙️', title: 'Paramètres', view: 'settings',
    intro: "Tout se configure ici : e-mail, Google, IA, contacts, mises en page, notifications.",
    items: [
      { q: 'Comment configurer l’envoi d’e-mails ?', a: "Paramètres → E-mail : serveur SMTP (hôte, port, identifiants, expéditeur). Une fois configuré, les e-mails d'étape partent automatiquement.", where: 'Paramètres → E-mail', kw: 'smtp e-mail envoi configurer expediteur' },
      { q: 'Comment habiller les e-mails à la charte ?', a: "Paramètres → Mise en page des e-mails : gabarit HTML compatible messageries, aperçu en direct, et un interrupteur pour activer/désactiver l'habillage. {{contenu}} = le texte, {{logo}} = le logo.", where: 'Paramètres → Mise en page des e-mails', kw: 'e-mail html charte gabarit design logo' },
      { q: 'Où mettre la clé IA (Anthropic) ?', a: "Paramètres → Intelligence artificielle : la clé permet de lire et résumer les documents téléversés. Le reste du CRM marche sans.", where: 'Paramètres → IA', kw: 'ia intelligence artificielle anthropic cle document' },
      { q: 'Où renseigner les contacts (recruteur, marque) ?', a: "Paramètres → Contacts : ces informations alimentent les variables des e-mails ({email_recruteur}, {representant}…).", kw: 'contacts recruteur representant marque variables' },
    ],
  },
  {
    icon: '🔔', title: 'Notifications',
    intro: "Être prévenu même quand le CRM est fermé.",
    items: [
      { q: 'Comment activer les notifications ?', a: "Paramètres → Notifications : activez le navigateur, puis le Web Push pour être notifié même l'application fermée. Astuce : nécessite le CRM en HTTPS.", where: 'Paramètres → Notifications', kw: 'notifications push navigateur web push https' },
    ],
  },
  {
    icon: '🔐', title: 'Compte & sécurité',
    intro: "Connexion et accès consultants.",
    items: [
      { q: 'Comment réinitialiser mon mot de passe ?', a: "Sur l'écran de connexion, utilisez la réinitialisation en ligne (avec le code administrateur). Chaque connexion est journalisée.", kw: 'mot de passe reset reinitialiser connexion securite' },
    ],
  },
]

function buildPrintHtml(groups: Group[]): string {
  const body = groups.map((g) => `
    <section>
      <h2>${g.icon} ${g.title}</h2>
      ${g.intro ? `<p class="intro">${g.intro}</p>` : ''}
      ${g.items.map((it) => `<div class="qa"><b>${it.q}</b><p>${it.a}${it.where ? ` <span class="where">— ${it.where}</span>` : ''}</p></div>`).join('')}
    </section>`).join('')
  return `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Guide — L'Atelier By CRM</title><style>
    @page{size:A4;margin:14mm}
    *{box-sizing:border-box}
    body{font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#232220;font-size:10pt;line-height:1.5;margin:0}
    h1{font-size:19pt;margin:0 0 2mm;color:#8D1D2C}
    .sub{color:#8A847C;font-size:9pt;margin:0 0 6mm}
    section{break-inside:avoid;margin:0 0 5mm}
    h2{font-size:11.5pt;margin:0 0 1.5mm;border-bottom:.4mm solid rgba(35,34,32,.15);padding-bottom:1mm}
    .intro{color:#6b4420;font-size:9pt;margin:0 0 2mm}
    .qa{margin:0 0 2mm}
    .qa b{font-size:9.5pt}
    .qa p{margin:.5mm 0 0}
    .where{color:#8D1D2C}
    footer{margin-top:6mm;border-top:.3mm solid rgba(35,34,32,.15);padding-top:2mm;color:#8A847C;font-size:7.5pt}
  </style></head><body>
    <h1>Prise en main — L'Atelier By CRM</h1>
    <p class="sub">Guide complet du fonctionnement du CRM · à conserver</p>
    ${body}
    <footer>L'Atelier By — Recrutement franchise · Généré depuis le CRM.</footer>
  </body></html>`
}

/** Centre de prise en main : recherche + guide complet, ouvrable depuis le menu profil. */
export default function GuideCenter({ onClose, onGo }: { onClose: () => void; onGo?: (view: string) => void }) {
  const [q, setQ] = useState('')
  const query = q.trim().toLowerCase()
  const groups = useMemo(() => {
    if (!query) return GUIDE
    return GUIDE
      .map((g) => ({ ...g, items: g.items.filter((it) => (it.q + ' ' + it.a + ' ' + (it.where || '') + ' ' + (it.kw || '') + ' ' + g.title).toLowerCase().includes(query)) }))
      .filter((g) => g.items.length > 0)
  }, [query])
  const count = groups.reduce((n, g) => n + g.items.length, 0)

  const print = () => {
    const w = window.open('', '_blank', 'width=900,height=1000')
    if (!w) return
    w.document.write(buildPrintHtml(query ? groups : GUIDE))
    w.document.close(); w.focus()
    setTimeout(() => w.print(), 250)
  }
  const go = (view?: string) => { if (view && onGo) { onGo(view); onClose() } }

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 220, display: 'flex', alignItems: 'flex-start', justifyContent: 'center', overflowY: 'auto', padding: '32px 16px', fontFamily: FONT }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 'min(820px, 96vw)', background: '#FCFBF8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, boxShadow: '0 30px 60px -20px rgba(28,25,22,.4)', overflow: 'hidden' }}>
        {/* En-tête + recherche (collant) */}
        <div style={{ position: 'sticky', top: 0, background: 'linear-gradient(180deg,#FCFBF8,#FCFBF8 70%,rgba(252,251,248,0))', padding: '20px 22px 14px', zIndex: 2 }}>
          <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, marginBottom: 12 }}>
            <div>
              <div style={{ fontSize: '19px', fontWeight: 700, color: '#232220' }}>Prise en main du CRM</div>
              <div style={{ fontSize: '13px', color: '#8A847C', marginTop: 3 }}>Cherchez une fonction ou une question — tout le fonctionnement du CRM sur une page.</div>
            </div>
            <div style={{ display: 'flex', gap: 8, flex: '0 0 auto' }}>
              <button onClick={print} title="Imprimer / PDF (A4)" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 14px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>🖨 Imprimer</button>
              <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 38, height: 38, cursor: 'pointer', fontSize: '15px', fontFamily: 'inherit' }}>✕</button>
            </div>
          </div>
          <div style={{ position: 'relative' }}>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#B8B2A8" strokeWidth="2" strokeLinecap="round" style={{ position: 'absolute', left: 14, top: '50%', transform: 'translateY(-50%)' }}><circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" /></svg>
            <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Rechercher : « envoyer un e-mail », « couleur candidat », « signature »…"
              style={{ width: '100%', border: '1px solid rgba(35,34,32,.16)', borderRadius: 12, padding: '12px 14px 12px 40px', fontSize: '14px', fontFamily: 'inherit', background: '#fff', outline: 'none' }} />
          </div>
          {!query && (
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 7, marginTop: 11 }}>
              {GUIDE.filter((g) => g.view).map((g) => (
                <button key={g.title} onClick={() => go(g.view)} style={{ border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '6px 12px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 5 }}>
                  <span>{g.icon}</span>{g.title}
                </button>
              ))}
            </div>
          )}
          {query && <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 10 }}>{count} résultat{count > 1 ? 's' : ''} pour « {q.trim()} »</div>}
        </div>

        {/* Corps du guide */}
        <div style={{ padding: '4px 22px 24px', maxHeight: 'calc(100vh - 220px)', overflowY: 'auto' }}>
          {groups.length === 0 && (
            <div style={{ textAlign: 'center', color: '#B8B2A8', fontSize: '14px', padding: '40px 0' }}>Aucun résultat. Essayez un autre mot (ex. « e-mail », « RDV », « document »).</div>
          )}
          {groups.map((g) => (
            <section key={g.title} style={{ marginBottom: 18 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 8, paddingBottom: 6, borderBottom: '1px solid rgba(35,34,32,.09)' }}>
                <span style={{ fontSize: '18px' }}>{g.icon}</span>
                <div style={{ fontSize: '15px', fontWeight: 700, color: '#232220', flex: 1 }}>{g.title}</div>
                {g.view && onGo && (
                  <button onClick={() => go(g.view)} style={{ border: 'none', background: 'none', color: ACCENT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', padding: '4px 6px' }}>Ouvrir →</button>
                )}
              </div>
              {g.intro && !query && <div style={{ fontSize: '12.5px', color: '#6b4420', marginBottom: 10 }}>{g.intro}</div>}
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {g.items.map((it) => (
                  <div key={it.q} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, padding: '12px 14px' }}>
                    <div style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220', marginBottom: 4 }}>{it.q}</div>
                    <div style={{ fontSize: '13px', color: '#4A4640', lineHeight: 1.55 }}>{it.a}</div>
                    {it.where && <div style={{ fontSize: '11.5px', color: ACCENT, marginTop: 6, fontWeight: 600 }}>📍 {it.where}</div>}
                  </div>
                ))}
              </div>
            </section>
          ))}
        </div>
      </div>
    </div>
  )
}
