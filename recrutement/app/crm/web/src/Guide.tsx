import { useMemo, useState } from 'react'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

type Entry = { q: string; a: string; where?: string; kw?: string }
type Group = { icon: string; title: string; view?: string; intro?: string; items: Entry[] }

/** Base de connaissance — « comment fonctionne le CRM », interrogeable. */
const GUIDE: Group[] = [
  {
    icon: '👤', title: 'Parcours & fiche candidat', view: 'parcours',
    intro: "L'écran d'arrivée du CRM. Une ligne par candidat ; la fiche, toujours la même, est le seul endroit où l'on fait avancer un dossier.",
    items: [
      { q: 'Que faut-il faire aujourd’hui ? (« À traiter »)', a: "Le premier filtre du Parcours, « À traiter », liste ce qui attend un geste : les nouveaux leads à appeler (arrivés seuls, page franchise ou Facebook/Instagram, depuis moins de 30 jours, sans rappel ni mouvement), les rappels échus ou du jour, les dossiers bloqués sur une étape, les fiches sans e-mail. Un badge dit le motif sur chaque ligne ; l'ordre est fixe (nouveaux leads, rappels, blocages, e-mails manquants). Pas de croix : un clic ouvre la fiche, et le dossier sort de la liste par le geste qu'il attend — appel consigné, note, e-mail, étape validée, rappel posé ou arrêt. C'est ce que faisait l'ancien Accueil.", where: 'Parcours → À traiter', kw: 'a traiter actions requises nouveau lead appeler rappel echu bloque sans email accueil journee cockpit' },
      { q: 'Que montrent les filtres En cours · Dormants · Tous · Arrêtés ?', a: "En cours = un rappel posé, une étape franchie ou un mouvement depuis moins de 30 jours. Dormants = rien de tout cela. Tous = tous les dossiers ouverts. Arrêtés = les parcours arrêtés ou aboutis (les anciennes Archives) ; la fiche se rouvre d'un clic.", where: 'Parcours', kw: 'vivant dormant arretes archives filtre' },
      { q: 'Comment chercher une fonction ou un candidat rapidement ?', a: "La barre de recherche en haut cherche dans les candidats, les e-mails, les documents et les modèles. Dans le Parcours, le champ « Chercher » filtre aussi la liste (notes comprises). Ctrl/⌘ + K ouvre la barre de commande, de n'importe quel écran.", where: 'Barre supérieure', kw: 'recherche globale search trouver commande' },
      { q: 'Comment écrire à plusieurs candidats ?', a: "Filtrez la liste (périmètre, lieu, recherche) puis « ✉ Écrire à ces N » : un seul composeur, e-mail ou SMS, dans la langue de chacun. Les candidats sans adresse sont nommés avant l'envoi.", where: 'Parcours → Écrire à ces N', kw: 'groupe diffusion newsletter sms plusieurs repertoire' },
      { q: 'Comment faire avancer un candidat ?', a: "Ouvrez sa fiche : « Valider l'étape » en bas (grisé avec sa raison s'il manque une pièce requise). L'e-mail de l'étape s'affiche en aperçu avant de partir.", where: 'Fiche → Valider l’étape', kw: 'valider etape avancer pipeline' },
      { q: 'Comment consigner un appel ?', a: "« 📞 Appel » dans le fil de la fiche : vous dites ce qui s'est passé (a répondu, en attente, pas de réponse) et le CRM pose la relance suivante.", where: 'Fiche → Fil → Appel', kw: 'appel telephone relance rappel' },
      { q: 'Écrire, renvoyer, rendez-vous : quelle différence ?', a: "« ✉️ Écrire » (en haut de la fiche) = un message libre. « ↻ Renvoyer l'e-mail » = le message de l'étape. « 📅 Rendez-vous » = la fenêtre de rendez-vous, qui envoie UNE confirmation au candidat (avec le .ics).", where: 'Fiche', kw: 'ecrire renvoyer email rendez-vous message' },
      { q: 'Comment arrêter un parcours ?', a: "« ⛔ Arrêter le parcours » (toujours en bas à droite de la fiche) : motif, note, et e-mail facultatif au candidat. L'onglet « Le garder autrement » laisse le parcours ouvert avec un statut (Newsletter, À recontacter…).", where: 'Fiche → Arrêter le parcours', kw: 'abandon arreter cloturer motif garder autrement' },
      { q: 'Dans quelle langue part le courrier ?', a: "Dans celle du candidat (FR, NL ou EN), réglée sur sa fiche (onglet Profil). Les modèles s'écrivent en français ; leurs traductions se relisent dans Paramètres → Étapes du parcours → 2. Envois → 🌐 Traductions.", where: 'Fiche → Profil', kw: 'langue neerlandais anglais traduction nl en' },
    ],
  },
  {
    icon: '📣', title: 'Leads Facebook / Instagram', view: 'leads',
    intro: "Les demandes arrivées par les formulaires de prospects Meta : les récupérer, régler leurs formulaires, les retrouver. La connexion à Meta se règle dans Paramètres → Intégrations.",
    items: [
      { q: 'À quoi sert « ↻ Rafraîchir » ?', a: "Il relit tout de suite chez Meta les leads des trois derniers jours qui ne seraient pas arrivés (un webhook perdu) — ce que le cron fait seul toutes les heures. La ligne sous le bouton dit ce qu'il a trouvé : nouveaux leads, déjà suivis, sans e-mail, erreurs, ou « rien de nouveau ». Tant que le rattrapage automatique n'a pas démarré (avant l'import de l'historique), il est silencieux : les fiches sont créées sans aucun e-mail.", where: 'Leads → Rafraîchir', kw: 'rafraichir rattrapage webhook perdu recuperer meta facebook instagram cron' },
      { q: 'Que veut dire « Formulaires à valider » ?', a: "Chaque formulaire Meta donne à ses leads une langue et un emplacement. Une ligne est « à valider » tant que rien n'est enregistré (l'emplacement que son nom suggère est prérempli, pas retenu), si son emplacement n'est plus actif, ou s'il est déclaré en anglais chez Meta et laissé à « Langue de Meta » — choisissez alors la langue sur la ligne. « Valider » enregistre la ligne ; « Tout valider » toutes celles qui attendent, sauf celles dont la langue reste à choisir. « modifié » = retouché, pas encore enregistré ; « ✓ validé » = ses prochains leads prennent ce réglage.", where: 'Leads → Formulaires à valider', kw: 'formulaire valider mapping emplacement langue anglais en_us suggestion tout valider archive' },
      { q: 'Que montre la liste « Derniers leads reçus » ?', a: "Les 200 derniers leads, du plus récent au plus ancien : date, personne (e-mail, téléphone), Facebook ou Instagram, formulaire, campagne, l'emplacement de sa fiche et son statut — fiche créée, déjà suivi, sans e-mail (pas de fiche : le numéro est en gras pour le rappeler), erreur (retentée au prochain rattrapage). Un clic sur une ligne ouvre la fiche du candidat. Filtres : « À rappeler — sans e-mail », « Erreurs ».", where: 'Leads → Derniers leads reçus', kw: 'journal liste leads recus statut sans email erreur telephone fiche emplacement campagne' },
      { q: 'Comment importer les leads passés ?', a: "« Importer l'historique » en bas de l'écran, une fois au branchement, APRÈS avoir validé les formulaires : de 1 à 90 jours. Silencieux par défaut (ni accusé au candidat, ni alerte à l'équipe ; la case « Envoyer l'accusé et prévenir l'équipe » change cela). Un import complet d'au moins 3 jours démarre le rattrapage automatique horaire. Un lead déjà reçu n'est jamais recréé.", where: 'Leads → Importer l’historique', kw: 'import historique leads passes silencieux accuse 90 jours' },
      { q: 'Où se règle la connexion à Facebook ?', a: "Paramètres → Intégrations → Formulaires Facebook / Instagram : ID et clé de l'application, Page, jeton, adresse de rappel, « Prévenir à chaque nouveau lead », puis « Connecter et tester ». Le bouton « Voir les leads → » ramène ici.", where: 'Paramètres → Intégrations', kw: 'connexion jeton page application webhook adresse rappel prevenir nouveau lead' },
    ],
  },
  {
    icon: '📍', title: 'Emplacements', view: 'locations',
    intro: "Deux vues du même onglet : qui vise quel lieu, et la gestion des lieux eux-mêmes.",
    items: [
      { q: 'Où voir les candidats d’un emplacement ?', a: "Dans le Parcours : cliquez le badge du lieu, sous l’en-tête — la liste ne garde que ses candidats, et « ✉ Écrire à ces N » leur écrit. Emplacements → « Carte des emplacements » montre les lieux à leur place (chiffre = parcours en cours, couleur = phase du plus avancé) ; un lieu choisi sur la carte propose « Voir dans le Parcours ». Archiver ou Libérer un lieu : « Gérer les emplacements ».", where: 'Parcours', kw: 'localisation lieu carte candidats ecrire emplacement' },
      { q: 'Comment gérer les emplacements ?', a: "Emplacements → « Gérer les emplacements » : liste, fiche avec photo et études de marché, dossiers d'implantation (🖨 complet ou 1 page).", where: 'Emplacements → Gérer', kw: 'emplacements opportunites points vente photo archiver portail dossier' },
      { q: 'Comment retenir le candidat final d’un lieu ?', a: "Depuis sa fiche, « ★ Retenir pour <lieu> » : l'emplacement lui est attribué et archivé, les autres candidats du lieu sont prévenus (ou gardés ouverts, au choix).", where: 'Fiche → Retenir', kw: 'retenir attribuer emplacement final' },
    ],
  },
  {
    icon: '📄', title: 'Documents', view: 'documents',
    intro: "Générer le document d'un candidat et retrouver tout ce qui a été produit ou reçu.",
    items: [
      { q: 'Comment générer un document pour un candidat ?', a: "Documents → Modèles → Générer (ou en un clic depuis la fiche si le modèle est relié à l'étape). Les variables se remplissent seules.", where: 'Documents → Modèles', kw: 'generer document pdf apercu contrat dip' },
      { q: 'Où créer ou modifier un modèle ?', a: "Dans Paramètres → Documents & mise en page — un seul éditeur, avec les étapes liées. Le papier à en-tête et l'habillage des e-mails s'y règlent aussi.", where: 'Paramètres → Documents & mise en page', kw: 'modele template creer editer mise en page charte' },
      { q: 'Comment faire signer un document (DocuSign) ?', a: "Depuis un document généré, l'envoi à la signature électronique se fait en un clic si DocuSign est configuré (Paramètres → Intégrations).", kw: 'signature docusign electronique signer' },
    ],
  },
  {
    icon: '📅', title: 'Rendez-vous', view: 'rendezvous',
    intro: "L'agenda des rendez-vous, synchronisé avec Google.",
    items: [
      { q: 'Comment prendre un rendez-vous ?', a: "Depuis la fiche (« 📅 Rendez-vous ») ou l'onglet Rendez-vous. Le candidat reçoit une confirmation dans sa langue, avec le .ics et les annexes choisies.", where: 'Fiche → Rendez-vous', kw: 'rdv rendez-vous prise agenda ics invitation' },
      { q: 'Comment connecter Google Agenda ?', a: "Paramètres → Intégrations → Google : compte de service, ID de l'agenda, test de connexion. Le bouton « ⚙ Google Agenda » de l'onglet Rendez-vous y mène.", where: 'Paramètres → Intégrations', kw: 'google agenda calendar compte service connexion' },
      { q: 'Où gérer les lieux de rendez-vous ?', a: "Paramètres → Paramètres généraux → Lieux de rendez-vous (nom, adresse, responsable de site).", where: 'Paramètres → Paramètres généraux', kw: 'lieux adresse centrale pilote franchise' },
    ],
  },
  {
    icon: '💬', title: 'Messagerie', view: 'messagerie',
    intro: "Tous les e-mails, envoyés et reçus, reliés aux candidats.",
    items: [
      { q: 'Comment recevoir les réponses des candidats ?', a: "Paramètres → Intégrations → E-mail : activez la réception IMAP (mêmes identifiants) et l'intervalle d'actualisation. Le bouton « ⚙ E-mail » de la Messagerie y mène.", where: 'Paramètres → Intégrations → E-mail', kw: 'imap reception reponses relever actualisation' },
      { q: 'Puis-je supprimer un e-mail ?', a: "On ne supprime pas : on masque. L'e-mail sort de la vue mais reste conservé.", kw: 'supprimer masquer cacher archive' },
    ],
  },
  {
    icon: '📊', title: 'Analyse', view: 'analyse',
    intro: "Les chiffres du recrutement.",
    items: [
      { q: 'Que montre l’écran Analyse ?', a: "En tête, les six indicateurs du recrutement (filtrables par période, lieu, campagne ; cliquez une tuile pour le détail), puis les leads par emplacement, les arrêts par étape, les motifs et les coûts.", where: 'Onglet Analyse', kw: 'analyse statistiques indicateurs tuiles leads clotures motifs couts' },
    ],
  },
  {
    icon: '🏗️', title: 'Implantations',
    intro: "Le dossier financier et technique d'un point de vente (menu du compte → Implantations).",
    items: [
      { q: 'Comment est structuré un dossier d’implantation ?', a: "Implantation, Investissement, Exploitation : le référentiel réseau sert de base, un devis ou une facture le remplace ligne à ligne. « Dossier complet » et « Dossier 1 page » produisent le PDF pour le banquier ; « Dossier type » la première présentation au candidat (sans étude de marché ni catalogue, exploitation sur 3 ans).", where: 'Menu du compte → Implantations', kw: 'implantation dossier type budget apport endettement pdf banquier candidat présentation' },
    ],
  },
  {
    icon: '⚙️', title: 'Paramètres', view: 'settings',
    intro: "Six onglets ; chaque réglage n'existe qu'à un seul endroit. La recherche en tête des Paramètres trouve un réglage par mot-clé.",
    items: [
      { q: 'Où est quoi ?', a: "Étapes du parcours (e-mails, pièces, rendez-vous, phases, traductions) · Formulaires · Espace candidat & page franchise · Documents & mise en page (modèles, papier, e-mails) · Paramètres généraux (contacts, lieux, motifs d'arrêt, leads sans réponse, campagnes) · Intégrations (e-mail, SMS, connexion Facebook / Instagram, Google, IA, DocuSign). Les leads Facebook / Instagram eux-mêmes — formulaires à valider, liste, import — ont leur onglet, Leads.", kw: 'parametres onglets reglages ou' },
      { q: 'Comment configurer les SMS ?', a: "Paramètres → Intégrations → SMS (SMSAPI) : jeton OAuth avec la permission « sms », plateforme .com ou .pl selon le compte, et la Belgique autorisée dans les pays d'envoi.", where: 'Paramètres → Intégrations → SMS', kw: 'sms smsapi jeton pays 101 112' },
      { q: 'Comment activer les notifications ?', a: "Paramètres → Paramètres généraux → Notifications : navigateur puis Web Push pour être prévenu même CRM fermé (HTTPS requis).", where: 'Paramètres → Paramètres généraux', kw: 'notifications push navigateur web push https' },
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
