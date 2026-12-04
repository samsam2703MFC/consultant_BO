/* La tablette du poste (module Formation › Standards, SOP) — lire une SOP pas à pas, répondre au quiz, faire valider « vu faire » par la responsable.
 *
 * ?shop=<magasin>&poste=<cuisson|production|vente|nettoyage> — l'onglet SOP de l'app Cuisine ouvre cette page.
 * On s'identifie comme pour les checklists : son nom, puis son PIN (vérifié au panel par le cockpit ; le PIN ne
 * reste jamais dans la tablette). Sans identification on peut lire, mais rien n'est compté. Après 10 minutes sans
 * geste, la tablette se déconnecte : elle est partagée.
 * API : ../api/cockpit/formation/sop/tablette/* (src/sop.php), à côté du module Formation.
 *
 * TROIS GRANDS ONGLETS (06/11/2026, client : « la tablette doit être orientée opérationnel, donc les SOP : Ouverture ·
 * Journée de travail · Fermeture ; c'est le mode d'emploi pour la tablette ») : chaque onglet montre les SOP de son
 * moment (journée = journée, après-midi, puis « au besoin » pour une SOP sans moment) ; l'onglet « Manuel » porte les
 * articles (« Comment ça marche » retiré le 07/11/2026, client : « take off »). L'onglet d'office suit l'heure (avant 11 h : ouverture ; à partir de 17 h : fermeture). Identifiée, la personne
 * voit d'abord SES SOP (« Mes postes » : un de ses postes v25, sinon son poste de tablette) et leur état (à lire, lu,
 * quiz, vu faire) ; « Tout le magasin » montre les autres. Les anciens onglets « Ma journée » / « Toutes les SOP » sont
 * remplacés.
 *
 * OUVERTE ET LA MÊME POUR TOUS LES MAGASINS (06/11/2026, client : « la tablette doit être ouverte, et pour tous les
 * magasins la même chose » ; « je n'ai pas besoin du suivi pour les SOP ») : plus de PIN du magasin ni d'identification ;
 * la tablette est le mode d'emploi du travail en magasin. On lit les SOP pas à pas ; le quiz reste un exercice, corrigé
 * par le serveur sans rien enregistrer. LIRE UNE SOP = « UNE ÉTAPE, UNE CARTE » (maquette A, 07/11/2026) : la photo en
 * grand, une action par ligne, la barre en segments, « Toutes les étapes » dans un tiroir, « Qui prévenir » dans
 * l'en-tête ; deux gros boutons en bas ; balayer l'écran ou les flèches du clavier passent d'une étape à l'autre. Ce qui suit (PIN du magasin, PIN de l'employé, « vu faire ») décrit l'ancien
 * fonctionnement, dont les routes restent sur le serveur.
 *
 * Ancien : UNE SEULE TABLETTE PAR MAGASIN (lot 5 de la fusion, 06/11/2026, src/tablettes.php) : au premier lancement, le PIN DU
 * MAGASIN (6 chiffres, Cockpit › Formation › Manuel du réseau › Tablettes) ouvre l'appareil ; la session est gardée sur
 * l'appareil (jeton dans localStorage `foTablette`, envoyé en X-Tablette, et cookie). Le magasin vient de cette
 * session : ?shop= ne fait plus que pré-choisir le magasin à l'écran du PIN ; ?poste= et ?langue= (lien de l'app
 * Cuisine) gardent leur rôle. Ensuite, comme avant, le PIN DE L'EMPLOYÉ l'identifie et signe.
 *
 * LE FORMATEUR DE TROOPER (04/12/2026, maquette formation/docs/maquettes/formateur-trooper/suite/, validée : « 1 oui, 2 A,
 * 3 oui ») : dans Manuel › Manuel opératoire et dans un de ses articles ouvert, le poste formateur de Trooper (MET-32,
 * ../../trooper/formateur/formateur.js, monté ici). Fermé, « en ligne » et en petit : sous la liste, ou au-dessus des deux
 * gros boutons (la carte lui laisse une bande). Un clic : la carte de l'étape se replie à gauche, la conversation prend sa
 * hauteur à droite (en portrait : en bas). Il sait quel article et quelle partie on lit, et répond dans la langue de la
 * tablette (FR / NL). C'est LA TABLETTE QUI PARLE (« 2 A ») : le jeton de son appareil (X-Tablette), que Trooper fait
 * vérifier par la Formation ; une tablette sans appareil ouvert demande, dans la bulle, le PIN du magasin, une fois
 * (/formation/sop/tablette/appareil/ouvrir : la lecture reste ouverte à tous, comme avant). Budget par tablette et par
 * jour, réglé dans Trooper. Après 10 minutes sans geste, la conversation est oubliée (la tablette est partagée).
 */
(function () {
  'use strict';
  const API = '../api/cockpit';
  const Q = new URLSearchParams(location.search);
  const POSTES = ['cuisson', 'production', 'vente', 'nettoyage'];
  const INACTIF_MS = 10 * 60 * 1000;
  const CLE_APPAREIL = 'foTablette';         // le jeton de l'appareil (PIN du magasin), gardé sur la tablette
  const SHOP_LIEN = Q.get('shop') || '';     // le magasin demandé par le lien : seulement pré-choisi
  const T = {
    fr: { titre: 'SOP', poste: { cuisson: 'Cuisson', production: 'Production', vente: 'Vente', nettoyage: 'Nettoyage', tous: 'Toutes' },
      quiLit: 'Qui lit ?', quiLitS: 'Choisis ton nom, puis tape ton PIN — comme pour les checklists.', pinDe: 'PIN de', anonyme: 'Personne d’identifié',
      lireSans: 'Sans identification, on peut lire, mais rien n’est compté.', changer: 'Changer de personne', sortir: 'Se déconnecter',
      vus: 'vues faire', quiz: 'quiz réussis', lues: 'lues', etapes: 'étapes', etape: 'Étape', crit: 'Point critique',
      prec: '← Précédente', suiv: 'C’est fait · suivante →', fini: 'J’ai tout lu ✓', faites: 'étapes faites', faite: 'étape faite', restent: 'restantes', sur: 'sur', toutesEtapes: 'Toutes les étapes', ensuite: 'Ensuite', quiPrevenir: 'Qui prévenir', fermer: 'Fermer', critCourt: 'critique',
      st: { non: 'à lire', lu: 'lue · quiz à faire', quiz: 'quiz réussi · à voir faire', vu: 'vue faire ✓', a_revoir: 'nouvelle version · à revoir' },
      aValider: 'à valider', aValiderS: 'À valider : lisible, sans quiz ni validation pour l’instant.', sansComp: 'Autres SOP',
      question: 'Question', valider: 'Valider', reussi: 'Quiz réussi', rate: 'Pas encore', relire: 'Relire la SOP', recommencer: 'Recommencer le quiz',
      demander: 'Demander à être vu(e) faire', plusTard: 'Plus tard', reste: 'Il reste à être vu(e) faire par la responsable du magasin, sur le poste.',
      vuFaire: 'Vu faire', vuFaireS: 'La responsable a vu faire cette SOP, sur place.', responsable: 'Responsable', pasEncore: 'Pas encore', okVu: '✓ Vu faire',
      noteP: 'Une remarque (facultatif)', compAcq: 'Compétence acquise', compEnc: 'Compétence', retour: '← Les SOP', identifie: 'Identifie-toi pour que ta lecture soit comptée.',
      faux: 'À revoir', okLu: 'Lecture enregistrée', erreurCharge: 'Impossible de charger les SOP', pasDeQuiz: 'Cette SOP n’a pas de quiz.',
      journee: 'Ma journée', toutes: 'Toutes les SOP', sesPostes: 'Mes postes', rienJournee: 'Aucun standard n’est encore rangé pour tes postes.',
      moment: { ouverture: 'Ouverture', journee: 'Journée', 'apres-midi': 'Après-midi', fermeture: 'Fermeture', autres: 'Autres moments' },
      onglets: { ouverture: 'Ouverture', journee: 'Journée de travail', fermeture: 'Fermeture', manuel: 'Manuel' }, manuel: 'Mode d’emploi du magasin', okFin: 'SOP lue jusqu’au bout',
      ongletsS: { ouverture: 'avant les clients', journee: 'du début à la fin', fermeture: 'jusqu’au coffre', manuel: 'articles' }, article1: 'article',
      reserveT: 'Documents du responsable', dashT: 'Le dashboard magasin, onglet par onglet', sousMan: { fr: ['Franchisé', 'docs', 'et responsable'], co: ['Consultant', 'articles', 'visites et contrôles'], ma: ['Manuel opératoire', 'articles', 'le métier, pour tous'] }, reserve: 'réservé', pinResp: 'PIN du responsable', pinRespS: 'Ce document est réservé au franchisé et au responsable du magasin. Tape le PIN du responsable pour l’ouvrir.',
      rienManuel: 'Aucun article du manuel pour l’instant.', consultT: 'Pour les consultants', articlesT: 'Articles du manuel opératoire', partie: 'Partie', toutesParties: 'Toutes les parties', suivArt: 'Lu · suivante →', lue: 'partie lue', lues: 'parties lues', parties: 'parties',
      sousJ: { journee: 'Pendant la journée', 'apres-midi': 'L’après-midi', autres: 'Au besoin' }, mesPostes: 'Mes postes', toutMagasin: 'Tout le magasin',
      rienMoment: 'Aucune SOP pour ce moment.',
      etats: { non: 'à lire', lu: 'lu', quiz: 'quiz réussi', vu: 'vu faire', a_revoir: 'à revoir' }, standards: 'standards', panelCoche: 'cochée au panel',
      mag: { titre: 'Tablette du magasin', pin: 'PIN du magasin', aide: 'Les 6 chiffres donnés par le consultant, une seule fois sur cette tablette.', magasin: 'Magasin',
        ouvrir: 'Ouvrir', effacer: 'Effacer', ouverture: 'Ouverture…', fermer: 'Fermer la tablette', fermerQ: 'Fermer la tablette ? Il faudra retaper le PIN du magasin.',
        sansBoutique: 'Cette tablette n’est reliée à aucune boutique : à régler dans le Cockpit › Formation › Tablettes.', autre: 'Cette tablette est celle de « %s » : le lien demandait un autre magasin.',
        err: { pin: 'PIN du magasin inconnu.', archive: 'Cette tablette n’est plus active.', essais: 'Trop d’essais : réessayer dans 15 minutes.', suspendu: 'Ouverture suspendue (trop d’essais) : réessayer dans une heure.', reseau: 'Pas de connexion : réessayer.' } } },
    nl: { titre: 'SOP', poste: { cuisson: 'Bakken', production: 'Productie', vente: 'Verkoop', nettoyage: 'Schoonmaak', tous: 'Alle' },
      quiLit: 'Wie leest?', quiLitS: 'Kies je naam en tik je pincode — zoals bij de checklists.', pinDe: 'Pincode van', anonyme: 'Niet aangemeld',
      lireSans: 'Zonder aanmelding kun je lezen, maar niets wordt geteld.', changer: 'Andere persoon', sortir: 'Afmelden',
      vus: 'voorgedaan', quiz: 'quiz geslaagd', lues: 'gelezen', etapes: 'stappen', etape: 'Stap', crit: 'Kritiek punt',
      prec: '← Vorige', suiv: 'Klaar · volgende →', fini: 'Alles gelezen ✓', faites: 'stappen klaar', faite: 'stap klaar', restent: 'te gaan', sur: 'van', toutesEtapes: 'Alle stappen', ensuite: 'Daarna', quiPrevenir: 'Wie verwittigen', fermer: 'Sluiten', critCourt: 'kritiek',
      st: { non: 'te lezen', lu: 'gelezen · quiz te doen', quiz: 'quiz geslaagd · voor te doen', vu: 'voorgedaan ✓', a_revoir: 'nieuwe versie · opnieuw' },
      aValider: 'te valideren', aValiderS: 'Te valideren: leesbaar, nog zonder quiz of validatie.', sansComp: 'Andere SOP',
      question: 'Vraag', valider: 'Bevestigen', reussi: 'Quiz geslaagd', rate: 'Nog niet', relire: 'SOP opnieuw lezen', recommencer: 'Quiz opnieuw',
      demander: 'Vragen om voor te doen', plusTard: 'Later', reste: 'Nu nog voordoen voor de winkelverantwoordelijke, op de post.',
      vuFaire: 'Voorgedaan', vuFaireS: 'De verantwoordelijke heeft deze SOP zien uitvoeren, ter plaatse.', responsable: 'Verantwoordelijke', pasEncore: 'Nog niet', okVu: '✓ Voorgedaan',
      noteP: 'Een opmerking (facultatief)', compAcq: 'Competentie verworven', compEnc: 'Competentie', retour: '← De SOP', identifie: 'Meld je aan zodat je lezing telt.',
      faux: 'Opnieuw bekijken', okLu: 'Lezing bewaard', erreurCharge: 'De SOP konden niet geladen worden', pasDeQuiz: 'Deze SOP heeft geen quiz.',
      journee: 'Mijn dag', toutes: 'Alle SOP', sesPostes: 'Mijn posten', rienJournee: 'Er staat nog geen standaard voor jouw posten.',
      moment: { ouverture: 'Opening', journee: 'Overdag', 'apres-midi': 'Namiddag', fermeture: 'Sluiting', autres: 'Andere momenten' },
      onglets: { ouverture: 'Opening', journee: 'Werkdag', fermeture: 'Sluiting', manuel: 'Handboek' }, manuel: 'Handleiding van de winkel', okFin: 'SOP helemaal gelezen',
      ongletsS: { ouverture: 'vóór de klanten', journee: 'van begin tot einde', fermeture: 'tot aan de kluis', manuel: 'artikels' }, article1: 'artikel',
      reserveT: 'Documenten van de verantwoordelijke', dashT: 'Het winkeldashboard, tabblad per tabblad', sousMan: { fr: ['Franchisenemer', 'docs', 'en verantwoordelijke'], co: ['Consultant', 'artikels', 'bezoeken en controles'], ma: ['Operationeel handboek', 'artikels', 'het vak, voor iedereen'] }, reserve: 'voorbehouden', pinResp: 'PIN van de verantwoordelijke', pinRespS: 'Dit document is voorbehouden aan de franchisenemer en de verantwoordelijke van de winkel. Typ de PIN van de verantwoordelijke om het te openen.',
      rienManuel: 'Nog geen artikels in het handboek.', consultT: 'Voor de consultants', articlesT: 'Artikels van het operationeel handboek', partie: 'Deel', toutesParties: 'Alle delen', suivArt: 'Gelezen · volgende →', lue: 'deel gelezen', lues: 'delen gelezen', parties: 'delen',
      sousJ: { journee: 'Overdag', 'apres-midi': 'In de namiddag', autres: 'Indien nodig' }, mesPostes: 'Mijn posten', toutMagasin: 'Hele winkel',
      rienMoment: 'Geen SOP voor dit moment.',
      etats: { non: 'te lezen', lu: 'gelezen', quiz: 'quiz geslaagd', vu: 'voorgedaan', a_revoir: 'opnieuw' }, standards: 'standaarden', panelCoche: 'aangevinkt in het panel',
      mag: { titre: 'Tablet van de winkel', pin: 'Pincode van de winkel', aide: 'De 6 cijfers van de consultant, één keer op deze tablet.', magasin: 'Winkel',
        ouvrir: 'Openen', effacer: 'Wissen', ouverture: 'Bezig met openen…', fermer: 'Tablet afsluiten', fermerQ: 'Tablet afsluiten? De pincode van de winkel moet dan opnieuw ingetikt worden.',
        sansBoutique: 'Deze tablet is aan geen winkel gekoppeld: in te stellen in de Cockpit › Formation › Tablets.', autre: 'Deze tablet is die van “%s”: de link vroeg een andere winkel.',
        err: { pin: 'Onbekende pincode van de winkel.', archive: 'Deze tablet is niet meer actief.', essais: 'Te veel pogingen: probeer over 15 minuten opnieuw.', suspendu: 'Openen opgeschort (te veel pogingen): probeer over een uur opnieuw.', reseau: 'Geen verbinding: probeer opnieuw.' } } }
  };

  const S = {
    shop: '',          // la boutique du panel : celle de la session de l'appareil
    appareil: null,    // la tablette ouverte par le PIN du magasin : {id, nom, shop} ; null = écran du PIN du magasin
    etatLu: false, prechoix: null, autreShop: false, pinMag: '', pinMagErr: null,
    poste: Q.get('poste') || localStorage.getItem('foPoste') || 'tous',
    manSous: ['fr', 'co', 'ma'].includes(localStorage.getItem('foManSous')) ? localStorage.getItem('foManSous') : 'fr',
    langue: (Q.get('langue') || localStorage.getItem('foLangue')) === 'nl' ? 'nl' : 'fr',
    init: null, moi: null, jeton: null, suivi: {},
    vue: 'liste', sop: null, etape: 0, vuEtapes: {}, sens: '', qi: 0, reponses: [], choix: null, resultat: null,
    pinPour: null, pin: '', valideur: null, note: '', occupe: false, erreur: null,
    onglet: ongletDuMoment(), // ouverture · journee · fermeture · aide (06/11/2026)
    tout: false,              // identifiée : false = ses postes, true = tout le magasin
    acces: sessionStorage.getItem('foAcces') || null,   // le jeton du PIN du responsable (documents réservés), 4 h
    aOuvrir: null             // le document réservé qui attend le PIN
  };
  if (!POSTES.includes(S.poste)) { S.poste = 'tous'; }
  /** L'onglet d'office : l'heure du magasin (avant 11 h : ouverture ; à partir de 17 h : fermeture ; sinon la journée). */
  function ongletDuMoment() { const h = new Date().getHours(); return h < 11 ? 'ouverture' : h >= 17 ? 'fermeture' : 'journee'; }
  const $ = s => document.querySelector(s);
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const t = () => T[S.langue];
  const L = v => { if (!v) { return ''; } if (typeof v === 'string') { return v; } const o = S.langue === 'nl' ? 'fr' : 'nl'; return v[S.langue] || v[o] || ''; };
  const ini = n => String(n || '').split(/\s+/).map(x => x[0] || '').join('').slice(0, 2).toUpperCase();

  const jetonAppareil = () => { try { return localStorage.getItem(CLE_APPAREIL) || ''; } catch (e) { return ''; } };
  async function api(chemin, corps, methode) {
    const h = { Accept: 'application/json', 'Content-Type': 'application/json' };
    const ja = jetonAppareil();
    if (ja) { h['X-Tablette'] = ja; }
    const r = await fetch(API + chemin, { method: methode || (corps ? 'POST' : 'GET'), credentials: 'same-origin',
      headers: h, body: corps ? JSON.stringify(corps) : undefined });
    let d = null;
    try { d = await r.json(); } catch (e) { d = null; }
    // La session de l'appareil a pris fin (nouveau PIN, appareil déconnecté, tablette archivée) : retour au PIN du magasin.
    if (r.status === 401 && d && d.appareil) { appareilFerme(); }
    if (!r.ok) { const er = new Error((d && (d.error || d.erreur)) || ('HTTP ' + r.status)); er.code = d && d.code; er.status = r.status; throw er; }
    return d;
  }
  function appareilFerme() {
    try { localStorage.removeItem(CLE_APPAREIL); } catch (e) { /* stockage fermé */ }
    sessionStorage.removeItem('foJeton');
    S.appareil = null; S.shop = ''; S.init = null; S.jeton = null; S.moi = null; S.suivi = {}; S.vue = 'liste'; S.sop = null; S.pinMag = ''; S.etatLu = true;
    setTimeout(rendre, 0);   // l'écran du PIN du magasin, même si l'appelant ne redessine pas
  }
  function toast(m) {
    const el = document.createElement('div'); el.className = 'toast'; el.textContent = m; document.body.appendChild(el);
    setTimeout(() => el.remove(), 2600);
  }

  /* ── Session partagée : jeton en mémoire de l'onglet, déconnexion après 10 minutes sans geste ── */
  let minuterie = null;
  function actif() {
    clearTimeout(minuterie);
    if (S.jeton) { minuterie = setTimeout(() => { sortir(); }, INACTIF_MS); }
  }
  document.addEventListener('pointerdown', actif, { passive: true });
  function sortir() {
    S.jeton = null; S.moi = null; S.suivi = {}; S.pinPour = null; S.pin = ''; S.vue = 'liste'; S.sop = null;
    sessionStorage.removeItem('foJeton');
    rendre();
  }

  /** Au lancement : l'appareil est-il ouvert (PIN du magasin) ? Puis la tablette, comme avant. */
  async function demarrer() {
    S.etatLu = true; S.appareil = { nom: '' };
    return charger();
  }
  async function ouvrirAppareil() {
    if (S.pinMag.length !== 6 || S.occupe) { return; }
    S.occupe = true; S.pinMagErr = null; rendre();
    try {
      const r = await api('/formation/sop/tablette/appareil/ouvrir', { pin: S.pinMag });
      try { localStorage.setItem(CLE_APPAREIL, r.jeton); } catch (e) { /* le cookie de l'appareil suffit */ }
      S.appareil = r.magasin; S.shop = r.magasin.shop || ''; S.autreShop = !!(SHOP_LIEN && S.shop && SHOP_LIEN !== S.shop);
      S.pinMag = ''; S.occupe = false;
      return charger();
    } catch (x) { S.pinMagErr = (t().mag.err[x.code] || x.message || t().mag.err.reseau); S.pinMag = ''; }
    S.occupe = false; rendre();
  }
  async function fermerAppareil() {
    if (!confirm(t().mag.fermerQ)) { return; }
    try { await api('/formation/sop/tablette/appareil/fermer', {}); } catch (e) { /* fermée côté appareil quoi qu'il arrive */ }
    appareilFerme(); S.prechoix = null; rendre();
  }

  const SOP_LIEN = Q.get('sop') || '';   // ?sop=<id> : ouvrir ce document tout de suite (vue tablette du portail)
  async function charger() {
    try { S.init = await api('/formation/sop/tablette/init'); S.erreur = null; }
    catch (e) { S.erreur = t().erreurCharge + ' : ' + e.message; }
    if (SOP_LIEN && S.init && !S.lienOuvert) {
      S.lienOuvert = true;
      const s = (S.init.sops || []).find(x => x.id === SOP_LIEN);
      if (s) { S.onglet = ongletDe(s); }   // « ← » ramène à l'onglet du document
      return ouvrir(SOP_LIEN);
    }
    rendre();
  }

  /* ── Le PIN du magasin : il ouvre l'appareil, une fois (sop/tablette-magasin.css) ── */
  function vuePinMagasin() {
    const M = t().mag;
    const cases = [0, 1, 2, 3, 4, 5].map(i => `<span class="tbm-case${i < S.pinMag.length ? ' is-on' : ''}${i === S.pinMag.length && !S.occupe ? ' is-ici' : ''}">${i < S.pinMag.length ? '•' : ''}</span>`).join('');
    const touches = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'eff', '0', 'ok'];
    return `<div class="tbm"><div class="tbm-carte">
      <div class="tbm-haut"><img src="../img/logo.png" alt="L'Atelier By" class="tbm-logo"><span class="tbm-lg" role="group" aria-label="Langue">${['fr', 'nl'].map(l => `<button data-l="${l}" class="${S.langue === l ? 'is-on' : ''}">${l.toUpperCase()}</button>`).join('')}</span></div>
      <h1 class="tbm-titre">${esc(M.titre)}</h1>
      ${S.prechoix ? `<p class="tbm-mag"><span>${esc(M.magasin)}</span>${esc(S.prechoix.nom)}</p>` : ''}
      <p class="tbm-lab" id="tbm-lab">${esc(M.pin)}</p>
      <div class="tbm-cases" role="status" aria-labelledby="tbm-lab">${cases}</div>
      <p class="tbm-err" aria-live="polite">${S.pinMagErr ? esc(S.pinMagErr) : S.occupe ? esc(M.ouverture) : ''}</p>
      <div class="tbm-pave">${touches.map(k => k === 'eff' ? `<button class="tbm-t is-sec" data-pm="eff" aria-label="${esc(M.effacer)}" ${S.occupe || !S.pinMag ? 'disabled' : ''}>⌫</button>`
        : k === 'ok' ? `<button class="tbm-t is-ok" data-pm="ok" ${S.occupe || S.pinMag.length !== 6 ? 'disabled' : ''}>${esc(M.ouvrir)}</button>`
        : `<button class="tbm-t" data-pm="${k}" ${S.occupe || S.pinMag.length >= 6 ? 'disabled' : ''}>${k}</button>`).join('')}</div>
      <p class="tbm-aide">${esc(M.aide)}</p></div></div>`;
  }
  function touchePinMag(k) {
    if (S.occupe) { return; }
    if (k === 'eff') { S.pinMag = S.pinMag.slice(0, -1); S.pinMagErr = null; return rendre(); }
    if (k === 'ok') { return ouvrirAppareil(); }
    if (S.pinMag.length >= 6) { return; }
    S.pinMag += k; S.pinMagErr = null;
    if (S.pinMag.length === 6) { rendre(); return ouvrirAppareil(); }
    rendre();
  }
  // Un clavier branché (ou le pavé de l'iPad) sur l'écran du PIN du magasin.
  document.addEventListener('keydown', ev => {
    if (S.appareil || !S.etatLu) { return; }
    if (/^\d$/.test(ev.key)) { ev.preventDefault(); touchePinMag(ev.key); }
    else if (ev.key === 'Backspace') { ev.preventDefault(); touchePinMag('eff'); }
    else if (ev.key === 'Enter') { ev.preventDefault(); touchePinMag('ok'); }
  });

  /* ── L'en-tête ── */
  function entete(retour) {
    const m = S.init && S.init.magasin ? S.init.magasin.nom : t().manuel;
    const aide = S.vue === 'lecture' && S.sop && sectionsAide().length;
    return `<div class="tb-hd${S.sop ? ' tb-hd--sop' : ''}">${retour ? `<button class="tb-ret" data-a="liste" aria-label="${esc(t().retour)}">←</button>` : ''}${S.sop ? '' : `<img src="../img/logo.png" alt="L'Atelier">`}
      <div class="t"><span class="tt">${S.sop ? esc(L(S.sop.titre)) : esc(t().titre) + ' · ' + esc(m)}</span><small>${esc(S.sop ? (S.sop.code ? S.sop.code + ' · ' : '') + 'v' + S.sop.version : (S.poste === 'tous' ? t().poste.tous : t().poste[S.poste]))}</small></div>
      <span class="sp"></span>${aide ? `<button class="tb-qui" data-a="aide">${ICO_TEL}<span>${esc(t().quiPrevenir)}</span></button>` : ''}
      <span class="tb-bascule"><button data-l="fr" class="${S.langue === 'fr' ? 'on' : ''}">FR</button><button data-l="nl" class="${S.langue === 'nl' ? 'on' : ''}">NL</button></span>
</div>`;
  }

  /* ── La liste : trois grands onglets, Ouverture · Journée de travail · Fermeture, puis « Manuel » (les articles du
     manuel opératoire, 07/11/2026) ── */
  const ONGLETS = ['ouverture', 'journee', 'fermeture', 'manuel'];
  // Un document réservé (acces « responsable », 07/11/2026) se range dans Manuel, quel que soit son moment.
  const ongletDe = s => s.type === 'Article' || s.acces === 'responsable' || s.acces === 'consultant' ? 'manuel' : s.moment === 'ouverture' ? 'ouverture' : s.moment === 'fermeture' ? 'fermeture' : 'journee';
  function onglets() {
    const n = k => (S.init.sops || []).filter(s => ongletDe(s) === k && (k === 'manuel' || visible(s))).length;
    return `<div class="tb-moments" role="tablist">${ONGLETS.map(k => `<button role="tab" data-onglet="${k}" class="${S.onglet === k ? 'on' : ''}" aria-selected="${S.onglet === k}">
      <b>${esc(t().onglets[k])}</b><small>${n(k) + (k === 'manuel' ? ' ' + (n(k) === 1 ? t().article1 : t().ongletsS[k]) : ' SOP · ' + t().ongletsS[k])}</small></button>`).join('')}</div>`;
  }
  /** Un standard est de la journée de la personne : un de ses postes v25 est celui du standard (sinon l'ancien poste). */
  function pourMoi(s) {
    const p = (s.classement && s.classement.postes) || [];
    if (p.length) { return p.some(x => (S.moi.postesV25 || []).includes(x)); }
    return (S.moi.postes || []).includes(s.poste);
  }
  /** Ce que la liste montre : identifiée, ses postes (ou tout le magasin) ; sinon le poste choisi. */
  const visible = s => S.moi ? (S.tout || pourMoi(s)) : (S.poste === 'tous' || s.poste === S.poste);
  /** La formation d'un article (« FO-32 ») : les articles du manuel se rangent dans l'ordre des formations. */
  const foDe = s => ((s.classement || {}).formations || [])[0] || '';
  function vueListe() {
    if (!ONGLETS.includes(S.onglet)) { S.onglet = ongletDuMoment(); }
    const st = id => (S.suivi[id] || {}).statut || 'non';
    const ic = { non: '·', lu: 'L', quiz: 'Q', vu: '✓', a_revoir: '!' };
    // Les articles du manuel valent pour tout le monde : ils ne dépendent pas du poste choisi.
    const sops = (S.init.sops || []).filter(s => ongletDe(s) === S.onglet && (S.onglet === 'manuel' || visible(s)));
    // La journée se lit dans l'ordre : la journée, l'après-midi, puis ce qui se fait au besoin ; ouverture et fermeture par poste.
    // Le Manuel en trois (maquette B, 13/11/2026) : Franchisé · Consultant · Manuel opératoire, un bouton chacun.
    const parFo = (a, b) => foDe(a).localeCompare(foDe(b), 'fr', { numeric: true }) || L(a.titre).localeCompare(L(b.titre), 'fr');
    const parCode = (a, b) => String(a.code || '').localeCompare(String(b.code || ''), 'fr', { numeric: true });
    const sousDe = s => s.acces === 'responsable' ? 'fr' : s.acces === 'consultant' ? 'co' : 'ma';
    const groupes = S.onglet === 'manuel'
      ? (S.manSous === 'fr'
        ? [{ l: t().reserveT, res: true, sops: sops.filter(s => sousDe(s) === 'fr' && s.dossier !== '05').sort(parFo) },
          { l: t().dashT, res: true, sops: sops.filter(s => sousDe(s) === 'fr' && s.dossier === '05').sort(parCode) }]
        : [{ l: S.manSous === 'co' ? t().consultT : t().articlesT, cons: S.manSous === 'co', sops: sops.filter(s => sousDe(s) === S.manSous).sort(parFo) }])
      : S.onglet === 'journee'
      ? [['journee', t().sousJ.journee], ['apres-midi', t().sousJ['apres-midi']], ['autres', t().sousJ.autres]].map(([m, l]) => ({ l, sops: sops.filter(s => m === 'autres' ? !['journee', 'apres-midi'].includes(s.moment) : s.moment === m) }))
      : POSTES.map(p => ({ l: t().poste[p], sops: sops.filter(s => s.poste === p) })).concat([{ l: t().sansComp, sops: sops.filter(s => !POSTES.includes(s.poste)) }]);
    const corps = groupes.filter(g => g.sops.length).map(g => {
      const vus = g.sops.filter(s => st(s.id) === 'vu').length;
      return `<div class="tb-grp${g.res ? ' tb-grp--res' : g.cons ? ' tb-grp--cons' : ''}"><div class="sec-t">${esc(g.l)}${S.moi ? `<small>${vus} / ${g.sops.length} ${esc(t().vus)}</small>` : ''}</div>
        ${g.sops.map(s => `<button class="tb-sop" data-sop="${esc(s.id)}"><span class="st ${st(s.id)}">${ic[st(s.id)]}</span><span class="x"><b>${esc(L(s.titre))}${s.statut === 'a_valider' ? ` <span class="pill att">${esc(t().aValider)}</span>` : ''}</b>
          <small>${s.type === 'Article' ? `${foDe(s) ? esc(foDe(s)) + ' · ' : ''}${s.nbEtapes} ${esc(t().parties)}` : `${s.acces === 'responsable' ? 'SOP · ' : ''}${esc(t().poste[s.poste] || s.poste || '')} · ${s.nbEtapes} ${esc(t().etapes)}`}</small></span>${S.moi ? `<span class="pill ${st(s.id) === 'vu' ? 'ok' : st(s.id) === 'a_revoir' ? 'ko' : st(s.id) === 'non' ? '' : 'att'}">${esc(t().etats[st(s.id)])}</span>` : ''}<span class="fl">›</span></button>`).join('')}</div>`;
    }).join('') || `<div class="vide">${esc(S.onglet === 'manuel' ? t().rienManuel : S.moi && !S.tout ? t().rienJournee : t().rienMoment)}</div>`;
    const chips = S.moi
      ? `<div class="tb-chips"><button data-tout="0" class="${S.tout ? '' : 'on'}">${esc(t().mesPostes)}</button><button data-tout="1" class="${S.tout ? 'on' : ''}">${esc(t().toutMagasin)}</button></div>`
      : `<div class="tb-chips">${['tous'].concat(POSTES).map(p => `<button data-poste="${p}" class="${S.poste === p ? 'on' : ''}">${esc(t().poste[p])}</button>`).join('')}</div>`;
    // Les articles du manuel valent pour tous les postes : pas de filtre de poste sous l'onglet « Manuel ».
    const nSous = k => (S.init.sops || []).filter(s => ongletDe(s) === 'manuel' && sousDe(s) === k).length;
    const sousMan = `<div class="tb-moments tb-sousman" role="tablist">${['fr', 'co', 'ma'].map(k => `<button role="tab" data-mansous="${k}" class="${S.manSous === k ? 'on' : ''}" aria-selected="${S.manSous === k}"><b>${esc(t().sousMan[k][0])}</b><small>${nSous(k)} ${esc(nSous(k) === 1 ? t().sousMan[k][1].replace(/s$/, '') : t().sousMan[k][1])} · ${esc(t().sousMan[k][2])}</small></button>`).join('')}</div>`;
    return `<div class="tb-corps"><div class="tb-liste">${onglets()}${S.onglet === 'manuel' ? sousMan : chips}${corps}</div></div>`;
  }

  /** Le cadenas doré des documents réservés. */
  const ICO_CAD = '<svg class="cad" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
  const ICO_TEL = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg>';
  const ICO_LISTE = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>';
  /** Une photo d'étape : celles du dépôt (sop/photos/), celles envoyées par l'assistant de création (« u/… », servies par l'API). */
  const photoUrl = p => String(p).startsWith('u/') ? API + '/formation/sop/photo/' + encodeURIComponent(String(p).slice(2)) : 'photos/' + p;
  /** La vidéo d'une étape : YouTube ou Vimeo dans la page, sinon un lien. */
  function video(u) {
    const yt = /(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{6,20})/.exec(u), vi = /vimeo\.com\/(?:video\/)?(\d{5,12})/.exec(u);
    const src = yt ? 'https://www.youtube-nocookie.com/embed/' + yt[1] + '?rel=0' : vi ? 'https://player.vimeo.com/video/' + vi[1] : '';
    return src ? `<div class="tb-video"><iframe src="${esc(src)}" title="Vidéo" allow="fullscreen; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>`
      : `<a class="tb-video__lien" href="${esc(u)}" target="_blank" rel="noopener">▶ Vidéo ↗</a>`;
  }

  /** Le point critique : un triangle d'alerte au trait (design system §7.12), 28 px pour l'écran du poste. */
  const ALERTE = '<svg class="tb-alerte__i" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/></svg>';

  function cote() {
    if (S.moi) {
      const v = Object.values(S.suivi);
      const n = k => v.filter(x => x.statut === k).length;
      return `<div class="tb-cote"><h2>${esc(S.moi.nom)}</h2><div class="mini" style="font-size:13px">${esc((S.moi.postes || []).map(p => t().poste[p] || p).join(' · '))}</div>
        <div class="carte" style="background:var(--paper)"><div style="display:flex;gap:18px;font-size:14px"><span><b class="tb-n">${n('vu')}</b> ${esc(t().vus)}</span><span><b class="tb-n">${n('quiz')}</b> ${esc(t().quiz)}</span><span><b class="tb-n">${n('lu')}</b> ${esc(t().lues)}</span></div></div>
        <button class="tb-gros sec" data-a="sortir">${esc(t().changer)}</button><div class="mini" style="margin-top:auto">${esc(t().lireSans)}</div></div>`;
    }
    const pers = (S.init.personnes || []).filter(p => S.poste === 'tous' || p.valideur || (p.postes || []).includes(S.poste));
    return `<div class="tb-cote"><h2>${esc(t().quiLit)}</h2><div class="mini" style="font-size:13px">${esc(t().quiLitS)}</div>
      <div class="tb-pers">${pers.map(p => `<button data-pers="${p.id}" class="${S.pinPour === p.id ? 'on' : ''}"><b>${esc(p.nom)}</b><small>${esc((p.postes || []).map(x => t().poste[x] || x).join(' · '))}${p.valideur ? ' · ' + esc(t().responsable) : ''}</small></button>`).join('')}</div>
      ${S.pinPour ? pave(t().pinDe + ' ' + ((pers.find(p => p.id === S.pinPour) || {}).nom || ''), 'identifier') : ''}
      ${S.erreur ? `<div class="erreur">${esc(S.erreur)}</div>` : ''}
      <div class="mini" style="margin-top:auto;font-size:12px">${esc(t().lireSans)}</div>
      <button class="tbm-fermer" data-a="fermerTablette">${esc(t().mag.fermer)}</button></div>`;
  }

  function pave(titre, action) {
    return `<div class="lab" style="text-align:center;margin-top:6px">${esc(titre)}</div>
      <div class="points">${[0, 1, 2, 3].map(i => `<span class="${i < S.pin.length ? 'on' : ''}"></span>`).join('')}</div>
      <div class="pave">${['1', '2', '3', '4', '5', '6', '7', '8', '9', '⌫', '0', '✓'].map(k => `<button data-k="${k}" data-act="${action}" class="${k === '✓' ? 'ok' : ''}" ${S.occupe ? 'disabled' : ''}>${k}</button>`).join('')}</div>`;
  }

  /* ── Le pas à pas ── */
  function etapes() {
    const out = [];
    (S.sop.contenu.sections || []).forEach((sec, si) => sec.etapes.forEach(e => out.push(Object.assign({ si, section: sec.titre }, e))));
    return out;
  }
  /* Lire une SOP = « une étape, une carte » (07/11/2026, client : « l'UX ne va vraiment pas » sur la tablette en portrait,
     quatre maquettes inspirées des outils d'instructions de travail — Dozuki, SwipeGuide —, A retenue) : UNE étape à
     l'écran — la photo en grand en haut (4:3 ; à gauche en paysage), une action par ligne, le point critique en cadre
     rouge, « Ensuite » qui annonce l'étape suivante ; au-dessus, la barre en segments (une par étape) et « Toutes les
     étapes », qui ouvre le sommaire dans un tiroir (il ne prend jamais la place de l'étape) ; « Qui prévenir » dans
     l'en-tête quand la SOP a cette section. On avance par le bouton, en balayant ou par les flèches du clavier. */
  const RE_AIDE = /qui pr[ée]venir|en cas de doute|wie verwittigen|bij twijfel/i;
  // Typographie : jamais un « ou un » seul en bout de ligne, ni « : » en début de ligne (espaces insécables).
  const insec = v => String(v || '').replace(/« /g, '«\u00a0').replace(/ »/g, '\u00a0»').replace(/ ([:;?!])/g, '\u00a0$1');
  const lignesDe = x => insec(L(x.texte)).split('\n').map(l => l.trim()).filter(Boolean);
  const courtDe = x => { const l1 = lignesDe(x)[0] || ''; return insec(L(x.titre)) || (l1.length > 60 ? l1.slice(0, 58).replace(/\s+\S*$/, '') + '…' : l1); };
  /** Les sections « Qui prévenir / en cas de doute » de la SOP (le panneau de l'en-tête) ; vide = pas de bouton. */
  const sectionsAide = () => (S.sop.contenu.sections || []).filter(sec => RE_AIDE.test(L(sec.titre)));
  function vueLecture() {
    const E = etapes();
    if (!E.length) { return `<div class="vide">—</div>`; }
    const i = Math.min(S.etape, E.length - 1), e = E[i], nxt = E[i + 1];
    const art = S.sop.type === 'Article';   // un article du manuel : des « parties » plutôt que des étapes
    const dernier = i === E.length - 1;
    const faites = Object.keys(S.vuEtapes).length;
    const seg = E.length <= 40
      ? `<div class="tb-seg">${E.map((x, k) => `<i class="${k === i ? 'on' : S.vuEtapes[k] ? 'f' : ''}"></i>`).join('')}</div>`
      : `<div class="tb-seg tb-seg--continu"><i class="f" style="width:${Math.round(faites / E.length * 100)}%"></i></div>`;
    const ul = `<ul class="tb-li">${lignesDe(e).map(l => `<li>${esc(l)}</li>`).join('')}</ul>`;
    const media = (e.photo ? `<img class="photo" src="${esc(photoUrl(e.photo))}" alt="" data-zoom="${esc(photoUrl(e.photo))}">` : '') + (e.video ? video(e.video) : '');
    return `<div class="tb-pas">
      <div class="tb-avance">${seg}
        <div class="tb-ou"><span><b>${esc(art ? t().partie : t().etape)} ${i + 1}</b> ${esc(t().sur)} ${E.length} · ${esc(L(e.section))}</span>
          <button class="tb-toutes" data-a="sommaire">${ICO_LISTE}${esc(art ? t().toutesParties : t().toutesEtapes)}</button></div></div>
      <main class="tb-zone" data-balayage><article class="tb-carte${media ? ' avec' : ''}${S.sens ? ' ' + S.sens : ''}">
        ${media ? `<div class="tb-media">${media}</div>` : ''}
        <div class="tb-txt">${S.sop.statut === 'a_valider' ? `<div class="note">${esc(t().aValiderS)}</div>` : ''}
          <div class="tb-tete"><span class="tb-num">${esc(e.numero)}</span>${L(e.titre) ? `<h1>${esc(insec(L(e.titre)))}</h1>` : ''}</div>
          ${e.critique ? `<div class="tb-alerte">${ALERTE}<div class="tb-alerte__tx"><b>${esc(t().crit)}</b>${ul}</div></div>` : ul}
          ${nxt ? `<button class="tb-ensuite" data-a="suiv">${esc(t().ensuite)} · <b>${esc(nxt.numero)} ${esc(courtDe(nxt))}</b><span aria-hidden="true">›</span></button>` : ''}</div>
      </article></main>
      <div class="tb-pied"><button class="gb" data-a="prec" ${i === 0 ? 'disabled' : ''}>${esc(t().prec)}</button>
        ${dernier ? `<button class="gb g" data-a="fini">${esc(t().fini)}</button>` : `<button class="gb p" data-a="suiv">${esc(art ? t().suivArt : t().suiv)}</button>`}</div>
      ${S.sommaire ? sommaire(E, i) : ''}${S.aide ? panneauAide() : ''}</div>`;
  }
  /** Le tiroir « Toutes les étapes » : les sections et leurs étapes ; un toucher va à l'étape. */
  function sommaire(E, i) {
    let k = -1;
    const n = Object.keys(S.vuEtapes).length;
    // Un article se lit par parties : « Toutes les parties · 3 sur 11 parties lues ».
    const art = S.sop.type === 'Article', titre = art ? t().toutesParties : t().toutesEtapes;
    const fait = art ? (n > 1 ? t().lues : t().lue) : (n > 1 ? t().faites : t().faite);
    return `<button class="tb-voile" data-a="fermer" aria-label="${esc(t().fermer)}" tabindex="-1"></button><aside class="tb-tiroir" role="dialog" aria-label="${esc(titre)}">
      <div class="tb-tiroir__t"><span><b>${esc(titre)}</b><small>${n} ${esc(t().sur)} ${E.length} ${esc(fait)}</small></span>
        <button class="tb-ret" data-a="fermer" aria-label="${esc(t().fermer)}">✕</button></div>
      <div class="tb-tiroir__c">${(S.sop.contenu.sections || []).map(sec => `<div class="s">${esc(L(sec.titre))}</div>${sec.etapes.map(x => { k++;
        const fait = S.vuEtapes[k] && k !== i;
        return `<button class="r ${k === i ? 'on' : fait ? 'f' : ''}" data-etape="${k}"><i>${fait ? '✓' : esc(x.numero)}</i><span>${esc(courtDe(x))}</span>${x.critique ? `<em>${esc(t().critCourt)}</em>` : ''}</button>`; }).join('')}`).join('')}</div></aside>`;
  }
  /** « Qui prévenir » : les sections de la SOP qui le disent, dans un panneau. */
  function panneauAide() {
    return `<button class="tb-voile" data-a="fermer" aria-label="${esc(t().fermer)}" tabindex="-1"></button><aside class="tb-tiroir tb-tiroir--aide" role="dialog" aria-label="${esc(t().quiPrevenir)}">
      <div class="tb-tiroir__t"><b>${esc(t().quiPrevenir)}</b><button class="tb-ret" data-a="fermer" aria-label="${esc(t().fermer)}">✕</button></div>
      <div class="tb-tiroir__c">${sectionsAide().map(sec => sec.etapes.map(x => `<div class="tb-contact"><b>${esc(L(x.titre) || '')}</b><span>${esc(lignesDe(x).join(' '))}</span></div>`).join('')).join('')}</div></aside>`;
  }
  /** Avancer (d = 1 : l'étape est faite) ou reculer d'une étape ; aller à l'étape n (la frise). */
  function pas(d) {
    const N = etapes().length;
    if (d > 0) { S.vuEtapes[S.etape] = true; if (S.etape >= N - 1) { return rendre(); } S.etape++; }
    else { if (S.etape <= 0) { return; } S.etape--; }
    S.sens = d > 0 ? 'de-droite' : 'de-gauche';
    rendre();
  }
  function allerA(n) {
    if (n === S.etape) { return; }
    S.vuEtapes[S.etape] = true;
    S.sens = n > S.etape ? 'de-droite' : 'de-gauche';
    S.etape = n; rendre();
  }

  /* ── Le quiz ── */
  function vueQuiz() {
    const qs = S.sop.contenu.quiz || [];
    if (!qs.length) { return `<div class="tb-q"><div class="vide">${esc(t().pasDeQuiz)}</div><button class="tb-gros sec" data-a="liste">${esc(t().retour)}</button></div>`; }
    const q = qs[S.qi];
    const choix = (q.choix[S.langue] && q.choix[S.langue].some(x => x)) ? q.choix[S.langue] : q.choix[S.langue === 'nl' ? 'fr' : 'nl'];
    return `<div class="tb-q"><div class="mini" style="font-size:14px">${esc(L(S.sop.titre))} · ${esc(t().question)} ${S.qi + 1} / ${qs.length}</div>
      <div class="prog" style="margin:10px 0 18px;height:8px"><i class="pr" style="width:${Math.round(S.qi / qs.length * 100)}%"></i></div>
      <h1>${esc(L(q.question))}</h1>
      ${choix.map((c, j) => `<button class="tb-rep ${S.choix === j ? 'on' : ''}" data-choix="${j}">${esc(c)}</button>`).join('')}
      <button class="tb-gros" data-a="repondre" ${S.choix === null || S.occupe ? 'disabled' : ''}>${esc(t().valider)}</button></div>`;
  }

  function vueResultat() {
    const r = S.resultat;
    if (r.reussi && r.exercice) {
      return `<div class="tb-q" style="text-align:center"><div class="rond">✓</div><h1>${esc(t().reussi)} · ${r.score} / ${r.total}</h1>
        <button class="tb-gros" data-a="liste">${esc(t().retour)}</button></div>`;
    }
    if (r.reussi) {
      return `<div class="tb-q" style="text-align:center"><div class="rond">✓</div><h1>${esc(t().reussi)} · ${r.score} / ${r.total}</h1>
        <div class="carte" style="text-align:left;font-size:16px">${esc(t().reste)}</div>
        <button class="tb-gros" data-a="vu">${esc(t().demander)}</button><button class="tb-gros sec" data-a="liste">${esc(t().plusTard)}</button></div>`;
    }
    const qs = S.sop.contenu.quiz || [];
    return `<div class="tb-q" style="text-align:center"><div class="rond ko">!</div><h1>${esc(t().rate)} · ${r.score} / ${r.total}</h1>
      <div class="carte" style="text-align:left">${r.faux.map(i => `<div style="padding:6px 0;font-size:15px">✗ ${esc(L(qs[i].question))}</div>`).join('')}</div>
      <button class="tb-gros" data-a="relire">${esc(t().relire)}</button><button class="tb-gros sec" data-a="requiz">${esc(t().recommencer)}</button></div>`;
  }

  /* ── « Vu faire » : la responsable valide avec son PIN ── */
  function vueVu() {
    const vals = (S.init.personnes || []).filter(p => p.valideur && (!S.moi || p.id !== S.moi.id));
    if (S.valideur === null && vals.length === 1) { S.valideur = vals[0].id; }
    const v = vals.find(p => p.id === S.valideur);
    return `<div class="tb-corps"><div class="tb-liste"><div class="tb-q" style="margin-top:10px">
        <div class="mini" style="font-size:14px">${esc(S.moi ? S.moi.nom : '')} · ${esc(L(S.sop.titre))}</div><h1>${esc(t().vuFaire)}</h1>
        <div class="carte" style="font-size:16px">${esc(t().vuFaireS)}</div>
        <textarea class="in" style="min-height:80px;font-size:15px" placeholder="${esc(t().noteP)}" data-note>${esc(S.note)}</textarea>
        ${S.erreur ? `<div class="erreur" style="margin-top:10px">${esc(S.erreur)}</div>` : ''}
        <div style="display:flex;gap:10px;margin-top:12px"><button class="tb-gros sec" data-a="pasencore" ${!v || S.pin.length < 4 ? 'disabled' : ''}>${esc(t().pasEncore)}</button></div></div></div>
      <div class="tb-cote"><h2>${esc(t().responsable)}</h2>
        <div class="tb-pers">${vals.map(p => `<button data-val="${p.id}" class="${S.valideur === p.id ? 'on' : ''}"><b>${esc(p.nom)}</b><small>${esc(t().responsable)}</small></button>`).join('')}</div>
        ${v ? pave(t().pinDe + ' ' + v.nom, 'vu') : ''}</div></div>`;
  }

  /* ── Rendu et gestes ── */
  function rendre() {
    const el = $('#tb');
    document.documentElement.lang = S.langue;
    if (!S.etatLu) { el.innerHTML = '<div class="vide">…</div>'; return; }
    if (!S.init) { el.innerHTML = entete(false) + `<div class="vide">${esc(S.erreur || '…')}</div>`; return; }
    const vues = { liste: vueListe, lecture: vueLecture, quiz: vueQuiz, resultat: vueResultat, vu: vueVu, acces: vueAcces };
    el.innerHTML = entete(S.vue !== 'liste') + (vues[S.vue] || vueListe)();
    el.classList.toggle('tb--pas', S.vue === 'lecture');
    if (window.TrFormateur) { window.TrFormateur.actualiser(); }
    if (S.vue === 'lecture') {
      // Une nouvelle étape s'ouvre en haut de sa carte ; le sommaire s'ouvre sur l'étape affichée (sans faire défiler
      // la page elle-même).
      const zone = el.querySelector('.tb-zone'); if (zone && S.sens) { zone.scrollTop = 0; }
      const c = el.querySelector('.tb-tiroir__c'), on = c && c.querySelector('.r.on');
      if (on) { c.scrollTop = Math.max(0, on.offsetTop - c.clientHeight / 2 + on.offsetHeight / 2); }
    }
    S.sens = '';   // l'animation d'entrée ne joue qu'au changement d'étape (pas sur FR / NL)
  }

  async function ouvrir(id) {
    const ligne = ((S.init && S.init.sops) || []).find(x => x.id === id);
    // Un document réservé demande d'abord le PIN du responsable (une fois par onglet, 4 h).
    try {
      S.sop = await api('/formation/sop/tablette/sop/' + encodeURIComponent(id) + (S.acces ? '?acces=' + encodeURIComponent(S.acces) : ''));
      S.vue = 'lecture'; S.etape = 0; S.vuEtapes = {}; S.sommaire = false; S.aide = false; S.qi = 0; S.reponses = []; S.choix = null; S.resultat = null; S.valideur = null; S.pin = ''; S.note = ''; S.erreur = null;
      rendre(); window.scrollTo(0, 0);
    } catch (e) {
      // Jeton expiré ou refusé : on redemande le PIN.
      if (e.status === 403 && ligne && ligne.acces === 'responsable') { S.acces = null; sessionStorage.removeItem('foAcces'); S.vue = 'acces'; S.aOuvrir = id; S.pin = ''; S.erreur = null; return rendre(); }
      toast(e.message);
    }
  }

  /** Le PIN du responsable, avant un document réservé : cadenas doré, pavé numérique. */
  function vueAcces() {
    const s = ((S.init && S.init.sops) || []).find(x => x.id === S.aOuvrir);
    return `<div class="tb-corps"><div class="tb-acces"><div class="tb-acces__cad">${ICO_CAD}</div>
      <h2>${esc(s ? L(s.titre) : t().reserveT)}</h2><p>${esc(t().pinRespS)}</p>
      ${S.erreur ? `<div class="erreur">${esc(S.erreur)}</div>` : ''}${pave(t().pinResp, 'acces')}</div></div>`;
  }

  async function touche(k, act) {
    if (k === '⌫') { S.pin = S.pin.slice(0, -1); rendre(); return; }
    if (k !== '✓') { if (S.pin.length < 8) { S.pin += k; } rendre(); if (S.pin.length < 4 || k !== '✓') { return; } }
    if (S.pin.length < 4) { return; }
    S.occupe = true; S.erreur = null; rendre();
    try {
      if (act === 'identifier') {
        const r = await api('/formation/sop/tablette/identifier', { shop: S.shop, employe: S.pinPour, pin: S.pin });
        S.jeton = r.jeton; S.moi = r.personne; S.suivi = r.suivi || {};
        sessionStorage.setItem('foJeton', r.jeton);
        if (r.personne.langue && r.personne.langue !== S.langue) { S.langue = r.personne.langue; localStorage.setItem('foLangue', S.langue); }
        S.pinPour = null; S.tout = false; actif();
      } else if (act === 'vu') {
        await valider('vu');
      } else if (act === 'acces') {
        const r = await api('/formation/sop/tablette/acces', { pin: S.pin });
        S.acces = r.jeton; sessionStorage.setItem('foAcces', r.jeton);
        const id = S.aOuvrir; S.aOuvrir = null; S.pin = ''; S.occupe = false;
        return ouvrir(id);
      }
    } catch (e) { S.erreur = e.message; }
    S.pin = ''; S.occupe = false; rendre();
  }

  async function valider(decision) {
    const r = await api('/formation/sop/tablette/vu', { shop: S.shop, sop: S.sop.id, employe: S.moi.id, valideur: S.valideur, pin: S.pin, decision, note: S.note || null });
    S.suivi[S.sop.id] = Object.assign({}, S.suivi[S.sop.id] || {}, { statut: r.statut });
    let m = decision === 'vu' ? t().okVu : t().pasEncore;
    // Les compétences C-… de la SOP (Manuel du réseau) : celles acquises sont cochées au panel ; un refus se dit.
    const acq = (r.competences || []).filter(x => x.acquise);
    if (acq.length) {
      m = t().compAcq + ' : ' + acq.map(x => x.nom + (x.coche && x.coche.ok ? ' (' + t().panelCoche + ')' : x.coche ? ' · panel : ' + x.coche.erreur : '')).join(' · ');
    } else if ((r.competences || []).length) {
      m += ' · ' + r.competences.map(x => t().compEnc + ' ' + x.nom + ' ' + x.vues + ' / ' + x.total).join(' · ');
    } else if (r.competence && r.competence.acquise) {
      m = t().compAcq + ' : ' + r.competence.nom;
      // Cochée au panel pour la personne ; un refus du panel se dit, la validation reste enregistrée.
      if (r.competence.panel && !r.competence.panel.ok) { m += ' · panel : ' + r.competence.panel.erreur; }
    }
    else if (r.competence) { m += ' · ' + t().compEnc + ' ' + r.competence.vues + ' / ' + r.competence.total; }
    toast(m);
    S.vue = 'liste'; S.sop = null;
  }

  document.addEventListener('click', async ev => {
    const b = ev.target.closest('button, [data-zoom]');
    if (!b) { return; }
    const d = b.dataset;
    if (d.zoom) { const z = document.createElement('div'); z.className = 'zoom'; z.innerHTML = `<img src="${esc(d.zoom)}">`; z.onclick = () => z.remove(); document.body.appendChild(z); return; }
    if (d.pm) { return touchePinMag(d.pm); }
    if (d.l) {
      S.langue = d.l; localStorage.setItem('foLangue', S.langue);
      if (S.jeton) { api('/formation/sop/tablette/langue', { jeton: S.jeton, langue: S.langue }, 'PUT').catch(() => {}); }
      return rendre();
    }
    if (d.poste) { S.poste = d.poste; localStorage.setItem('foPoste', S.poste); return rendre(); }
    if (d.onglet) { S.onglet = d.onglet; return rendre(); }
    if (d.mansous) { S.manSous = d.mansous; try { localStorage.setItem('foManSous', S.manSous); } catch (e) { /* */ } return rendre(); }
    if (d.tout !== undefined) { S.tout = d.tout === '1'; return rendre(); }
    if (d.pers) { S.pinPour = +d.pers; S.pin = ''; S.erreur = null; return rendre(); }
    if (d.val) { S.valideur = +d.val; S.pin = ''; S.erreur = null; return rendre(); }
    if (d.k) { return touche(d.k, d.act); }
    if (d.sop) { return ouvrir(d.sop); }
    if (d.etape !== undefined) { S.sommaire = false; if (+d.etape === S.etape) { return rendre(); } return allerA(+d.etape); }
    if (d.choix !== undefined) { S.choix = +d.choix; return rendre(); }
    switch (d.a) {
      case 'liste': S.vue = 'liste'; S.sop = null; S.aOuvrir = null; S.pin = ''; S.erreur = null; S.sommaire = false; S.aide = false; return rendre();
      case 'sortir': return sortir();
      case 'fermerTablette': return fermerAppareil();
      case 'sommaire': S.sommaire = true; return rendre();
      case 'aide': S.aide = true; return rendre();
      case 'fermer': S.sommaire = false; S.aide = false; return rendre();
      case 'prec': return pas(-1);
      case 'suiv': return pas(1);
      case 'fini': {
        S.vuEtapes[S.etape] = true;
        if (!S.jeton) {
          if (S.sop.statut === 'a_valider' || !(S.sop.contenu.quiz || []).length) { toast(t().okFin); S.vue = 'liste'; S.sop = null; return rendre(); }
          S.vue = 'quiz'; S.qi = 0; S.reponses = []; S.choix = null; return rendre();
        }
        try { const r = await api('/formation/sop/tablette/lu', { jeton: S.jeton, sop: S.sop.id }); S.suivi[S.sop.id] = Object.assign({}, S.suivi[S.sop.id] || {}, { statut: r.statut }); toast(t().okLu); }
        catch (e) { toast(e.message); }
        if (S.sop.statut === 'a_valider' || !(S.sop.contenu.quiz || []).length) { S.vue = 'liste'; S.sop = null; return rendre(); }
        S.vue = 'quiz'; S.qi = 0; S.reponses = []; S.choix = null; return rendre();
      }
      case 'repondre': {
        S.reponses[S.qi] = S.choix; S.choix = null;
        if (S.qi < S.sop.contenu.quiz.length - 1) { S.qi++; return rendre(); }
        S.occupe = true;
        try { S.resultat = await api('/formation/sop/tablette/quiz', { jeton: S.jeton, sop: S.sop.id, reponses: S.reponses, acces: S.acces }); S.suivi[S.sop.id] = Object.assign({}, S.suivi[S.sop.id] || {}, { statut: S.resultat.statut }); S.vue = 'resultat'; }
        catch (e) { toast(e.message); }
        S.occupe = false; return rendre();
      }
      case 'relire': S.vue = 'lecture'; S.etape = 0; return rendre();
      case 'requiz': S.vue = 'quiz'; S.qi = 0; S.reponses = []; S.choix = null; return rendre();
      case 'vu': S.vue = 'vu'; S.pin = ''; S.valideur = null; S.erreur = null; return rendre();
      case 'pasencore':
        S.occupe = true;
        try { await valider('pas_encore'); } catch (e) { S.erreur = e.message; }
        S.pin = ''; S.occupe = false; return rendre();
    }
  });
  // Balayer l'étape : vers la gauche = suivante (l'étape est faite), vers la droite = précédente. Un geste surtout
  // vertical fait défiler le texte, sans changer d'étape.
  let toucheX = null, toucheY = 0;
  document.addEventListener('touchstart', ev => {
    toucheX = S.vue === 'lecture' && ev.touches.length === 1 && ev.target.closest('[data-balayage]') && !ev.target.closest('iframe') ? ev.touches[0].clientX : null;
    toucheY = ev.touches[0] ? ev.touches[0].clientY : 0;
  }, { passive: true });
  document.addEventListener('touchend', ev => {
    if (toucheX === null || !ev.changedTouches[0]) { return; }
    const dx = ev.changedTouches[0].clientX - toucheX, dy = ev.changedTouches[0].clientY - toucheY;
    toucheX = null;
    if (Math.abs(dx) < 70 || Math.abs(dx) < Math.abs(dy) * 1.5) { return; }
    pas(dx < 0 ? 1 : -1);
  }, { passive: true });
  document.addEventListener('keydown', ev => {
    if (S.vue !== 'lecture' || ev.target.closest('input, textarea')) { return; }
    if (ev.key === 'Escape' && (S.sommaire || S.aide)) { S.sommaire = false; S.aide = false; return rendre(); }
    if (S.sommaire || S.aide) { return; }
    if (ev.key === 'ArrowRight') { ev.preventDefault(); pas(1); }
    else if (ev.key === 'ArrowLeft') { ev.preventDefault(); pas(-1); }
  });
  document.addEventListener('input', ev => { if (ev.target.matches('[data-note]')) { S.note = ev.target.value; } });

  /* ── Le Formateur de Trooper (04/12/2026) : voir l'en-tête du fichier ── */
  const FO_LARGE = 1000;   // en dessous (la tablette en portrait) : la conversation en bas de l'écran
  const FO = {
    fr: { bonjour: 'Bonjour ! Comment puis-je t’aider ?', liste: 'Bonjour ! Tu feuillettes le Manuel opératoire. Comment puis-je t’aider ?',
      bulleArt: 'Une question sur cette étape ?', lis: (ti, i, n) => 'Bonjour ! Tu lis « ' + ti + ' », partie ' + i + ' sur ' + n + '. Comment puis-je t’aider ?',
      sugListe: [['Par où commencer ?', 'Je débute : quels articles du Manuel lire d’abord ?'], ['Trouver un article', 'Je cherche l’article qui explique un geste précis.'], ['Une vidéo', 'Je préfère une vidéo : laquelle regarder ?']],
      sugArt: [['Explique-moi cette étape', 'Explique-moi cette étape avec des mots simples.'], ['Pose-moi 3 questions', 'Pose-moi 3 questions pour vérifier que j’ai compris cette étape.'], ['La vidéo du geste', 'Y a-t-il une vidéo qui montre le geste de cette étape ?']],
      cx: 'Pour te répondre, cette tablette doit être ouverte avec le PIN du magasin, une seule fois. Le responsable du magasin le connaît.',
      cxPin: 'PIN du magasin (6 chiffres)', cxOk: 'Ouvrir la tablette', cxSix: 'Le PIN du magasin a 6 chiffres.', cxGarde: 'Cette tablette ne garde rien (stockage fermé) : je ne peux pas savoir de quel magasin elle est.' },
    nl: { bonjour: 'Hallo! Hoe kan ik je helpen?', liste: 'Hallo! Je bladert door het operationeel handboek. Hoe kan ik je helpen?',
      bulleArt: 'Een vraag over deze stap?', lis: (ti, i, n) => 'Hallo! Je leest « ' + ti + ' », deel ' + i + ' van ' + n + '. Hoe kan ik je helpen?',
      sugListe: [['Waar begin ik?', 'Ik ben nieuw: welke artikels van het handboek lees ik eerst?'], ['Een artikel zoeken', 'Ik zoek het artikel dat een bepaalde handeling uitlegt.'], ['Een video', 'Ik heb liever een video: welke bekijk ik?']],
      sugArt: [['Leg deze stap uit', 'Leg deze stap uit in eenvoudige woorden.'], ['Stel me 3 vragen', 'Stel me 3 vragen om te controleren of ik deze stap begrepen heb.'], ['De video van de handeling', 'Is er een video die de handeling van deze stap toont?']],
      cx: 'Om je te antwoorden moet deze tablet één keer geopend worden met de pincode van de winkel. De verantwoordelijke van de winkel kent hem.',
      cxPin: 'Pincode van de winkel (6 cijfers)', cxOk: 'De tablet openen', cxSix: 'De pincode van de winkel heeft 6 cijfers.', cxGarde: 'Deze tablet bewaart niets (opslag gesloten): ik kan niet weten van welke winkel hij is.' }
  };
  const fo = () => FO[S.langue];
  /** Un article du Manuel opératoire (ni un document du responsable, ni un article des consultants). */
  const estOperatoire = s => !!s && ongletDe(s) === 'manuel' && s.acces !== 'responsable' && s.acces !== 'consultant';
  const enLecture = () => S.vue === 'lecture' && estOperatoire(S.sop) && !!(S.sop.contenu && S.sop.contenu.sections);
  /** L'étape ouverte de l'article : [son rang (1…), le nombre d'étapes, l'étape]. */
  function etapeOuverte() { const E = etapes(), i = Math.min(S.etape, E.length - 1); return [i + 1, E.length, E[i] || {}]; }
  /** Sa place : fermé, en bas à droite (au-dessus des boutons en lecture) ; ouvert, à droite sur la hauteur de la carte (ou de
   * la liste), en portrait en bas de l'écran — la carte et la liste lui laissent la place par les règles de tablette.css. */
  function placeFormateur(ouvert) {
    const zone = S.vue === 'lecture' ? document.querySelector('.tb-zone') : null, hd = document.querySelector('.tb-hd');
    const rz = zone ? zone.getBoundingClientRect() : null;
    const haut = Math.round(rz ? rz.top : (hd ? hd.getBoundingClientRect().bottom : 0)) + 16;
    const bas = Math.round(rz ? window.innerHeight - rz.bottom : 0) + 16;
    if (!ouvert) { return 'right:20px;bottom:' + bas + 'px'; }
    if (window.innerWidth >= FO_LARGE) { return 'right:16px;top:' + haut + 'px;bottom:' + bas + 'px;max-height:none'; }
    const h = Math.max(300, Math.round((window.innerHeight - haut - bas) * 0.55));
    document.documentElement.style.setProperty('--trf-bas', (h + 32) + 'px');
    return 'left:16px;right:16px;width:auto;max-width:none;bottom:' + bas + 'px;height:' + h + 'px;max-height:none';
  }
  /** Un lien du Formateur : un article de la tablette s'ouvre ici ; le reste (vidéos…) dans le catalogue des manuels. */
  function articleDuLien(h) {
    const m = /^#\/m\/[a-z]{2,20}\/d\/([\w.\-]{1,40})$/.exec(h || '');
    return m && S.init && (S.init.sops || []).some(x => x.id === m[1]) ? m[1] : '';
  }
  const hoteFormateur = {
    cle: 'tbFormateur',
    forme: 'ligne',
    ici: () => !!S.init && (S.vue === 'liste' ? S.onglet === 'manuel' && S.manSous === 'ma' : enLecture() && !S.sommaire && !S.aide),
    ou: () => {
      const o = { vue: 'tablette', manuel: 'operatoire', manuel_nom: t().sousMan.ma[0], langue: S.langue };
      if (enLecture()) {
        const [i, n, e] = etapeOuverte();
        Object.assign(o, { doc: S.sop.id, titre: L(S.sop.titre), code: S.sop.code || '', partie: i, parties: n, partie_titre: courtDe(e) });
      }
      return o;
    },
    textes: () => {
      if (!enLecture()) { return { bulle: fo().bonjour, accueil: fo().liste, sug: fo().sugListe }; }
      const [i, n] = etapeOuverte();
      // Le titre court (« Les photos de contrôle », sans « : bien cadrer… ») : la bulle reste lisible.
      return { bulle: fo().bulleArt, accueil: fo().lis(L(S.sop.titre).split(' : ')[0], i, n), sug: fo().sugArt };
    },
    place: placeFormateur,
    // La tablette parle elle-même : le jeton de son appareil ; sans lui, « aucun » (jamais la session de quelqu'un d'autre).
    entetes: () => ({ 'X-Tablette': jetonAppareil() || 'aucun' }),
    connexion: {
      get texte() { return fo().cx; },
      get champs() { return [{ cle: 'pin', type: 'password', inputmode: 'numeric', maxlength: 6, placeholder: fo().cxPin }]; },
      get bouton() { return fo().cxOk; },
      envoyer: v => {
        const pin = String(v.pin || '').replace(/\D/g, '');
        if (pin.length !== 6) { return fo().cxSix; }
        return api('/formation/sop/tablette/appareil/ouvrir', { pin }).then(r => {
          try { localStorage.setItem(CLE_APPAREIL, r.jeton); } catch (e) { /* stockage fermé : dit plus bas */ }
          if (!jetonAppareil()) { return fo().cxGarde; }
          S.appareil = r.magasin; S.shop = (r.magasin && r.magasin.shop) || '';
          charger();   // l'en-tête dit désormais le magasin
          return '';
        }, x => t().mag.err[x.code] || x.message || t().mag.err.reseau);
      }
    },
    adresse: h => articleDuLien(h) ? h : '../catalogue/' + h,
    lien: h => {
      const id = articleDuLien(h);
      if (!id) { return false; }
      const s = (S.init.sops || []).find(x => x.id === id);
      if (s) { S.onglet = ongletDe(s); }
      ouvrir(id);
      return true;
    }
  };
  // La tablette est partagée : 10 minutes sans geste, la conversation est oubliée.
  let minuterieFo = null;
  function actifFormateur() {
    clearTimeout(minuterieFo);
    minuterieFo = setTimeout(() => { if (window.TrFormateur) { window.TrFormateur.oublier(); } }, INACTIF_MS);
  }
  document.addEventListener('pointerdown', actifFormateur, { passive: true, capture: true });
  document.addEventListener('keydown', actifFormateur, true);
  if (window.TrFormateur) { window.TrFormateur.monter(hoteFormateur); } else { (window.TrFormateurAttente = window.TrFormateurAttente || []).push(hoteFormateur); }

  demarrer();
})();
