/* Dashboard magasin › la roue › Réglages TF Buddy (03/12/2026, module 13 du transfert de TF Buddy ; Sam : « fais tout »).
 * Six écrans du panel TF Buddy en onglets d'une page ouverte depuis la roue (Paramètres) :
 *   - Appareils : la caisse qui imprime les nouvelles commandes en ligne, et les appareils du magasin ;
 *   - Imprimante d'étiquettes : la caisse qui imprime les étiquettes des produits (Zebra, depuis la caisse Windows, pas
 *     depuis ce navigateur), l'impression à la réception des produits de la cuisine ;
 *   - Paramètres de vente : les jours des menus, les prix des produits composés L, XL, XXL ;
 *   - Modèles de messages : facture, offre, commande de matières, relances ; le magasin règle la copie, la copie
 *     cachée et son complément, l'aperçu montre le message entier (texte seul, jamais le HTML de TF Buddy) ;
 *   - Mon profil : la personne connectée, sa langue dans TF Buddy, son PIN (window.DashTfb.changerPin : la session
 *     continue avec ses nouveaux jetons), ses postes et compétences ;
 *   - Abonnement : la licence TF Buddy du magasin, ses factures, le portail ou le paiement chez Stripe (nouvel onglet ;
 *     le retour de Stripe revient ici et vérifie le paiement).
 * Tout se lit et s'écrit dans TF Buddy (panel/src/reglages_tfb.php, GET|POST /dashboard/reglages/…), avec le compte du
 * magasin. Mise en page de la Caisse (caisse.css, .cai-*) ; ce qui est propre ici : reglages.css (.rgl-*). Sobre : pas de
 * badge, la couleur du texte dit l'état.
 *
 * `window.DashReglages.racine(shop, {apiBase, onglet, modele, onOnglet, retour})` rend l'élément du module ; `relire()`.
 */
(function () {
  'use strict';
  const esc = window.DashTfb.esc;
  const maj = window.DashTfb.maj;
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const JOURS = [[1, 'lundi'], [2, 'mardi'], [3, 'mercredi'], [4, 'jeudi'], [5, 'vendredi'], [6, 'samedi'], [7, 'dimanche']];
  const ONGLETS = [['appareils', 'Appareils'], ['etiquettes', 'Imprimante d’étiquettes'], ['vente', 'Paramètres de vente'], ['modeles', 'Modèles de messages'], ['profil', 'Mon profil'], ['abonnement', 'Abonnement']];
  const C_LICENCE = { active: 'cai-ok', trialing: 'cai-bleu', past_due: 'cai-ko' };
  const C_FACTURE = { paid: 'cai-ok', open: 'cai-att', void: 'cai-faible', uncollectible: 'cai-ko', draft: 'cai-faible' };

  const st = { shop: null, api: '../api/cockpit', el: null, onglet: 'appareils', onOnglet: null, D: {}, err: {}, lit: {}, msg: null, occ: null,
    f: {}, modele: { type: 'invoice', langue: 'fr' }, compQ: '', aboOuvert: false };

  /* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */
  // Le client commun du compte TF Buddy du magasin (tfb-magasin.js, DashTfb.client ; 03/12/2026).
  const C = window.DashTfb.client(st, { shopNombre: true, expire: 'post' });
  const { get, post } = C;

  const ROUTE = { appareils: '/dashboard/reglages/appareils', etiquettes: '/dashboard/reglages/etiquettes', vente: '/dashboard/reglages/vente',
    modeles: '/dashboard/reglages/modeles', profil: '/dashboard/reglages/profil', abonnement: '/dashboard/reglages/abonnement' };
  function charger(force) {
    const o = st.onglet;
    if (!force && (st.D[o] || st.lit[o])) { return; }
    st.lit[o] = true; st.err[o] = null; rendre();
    get(ROUTE[o], o === 'modeles' ? { type: st.modele.type, langue: st.modele.langue } : null).then(d => { recevoir(o, d); })
      .catch(e => { st.err[o] = e.message; st.D[o] = e.corps && e.corps.refus ? e.corps : null; })
      .finally(() => { st.lit[o] = false; rendre(); });
  }
  /** Une réponse reçue : gardée, et la saisie repart de ce qui est enregistré. */
  function recevoir(o, d) {
    st.D[o] = d;
    if (o === 'appareils') { st.f.imprimante = d.imprimante; }
    if (o === 'etiquettes') { st.f.etiquettes = { appareil: d.appareil, reception: d.reception }; }
    if (o === 'vente') { st.f.jours = d.menus ? d.menus.jours.slice() : null; st.f.prix = d.composes ? Object.assign({}, d.composes.prix) : null; }
    if (o === 'modeles' && d.modele) { st.f.modele = fModele(d.modele); }
    if (o === 'profil' && d.profil) { st.f.langue = d.profil.langue; }
  }
  /** Une écriture : la réponse est l'écran relu ; le message dit ce qui s'est passé. */
  function ecrire(o, p, corps, cle) {
    if (st.occ) { return Promise.resolve(); }
    st.occ = cle || p; st.msg = null; rendre();
    return post(p, corps).then(d => { recevoir(o, d); st.msg = { texte: d.texte || 'Enregistré.' }; })
      .catch(e => { st.msg = { err: e.message }; if (e.corps && e.corps.refus) { st.D[o] = e.corps; } })
      .finally(() => { st.occ = null; rendre(); });
  }

  /* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */
  const nf = (n, d) => Number(n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d });
  const fE = (n, dev) => n == null ? '—' : nf(n, 2) + (dev && dev !== 'EUR' ? ' ' + dev : ' €');
  function date(d) { if (!d) { return '—'; } const [a, m, j] = d.slice(0, 10).split('-'); return `${+j} ${MOIS[+m - 1]} ${a}`; }
  const attente = t => C.attente(t);
  function message() { const m = st.msg; return m ? `<div class="cai-msg ${m.err ? 'cai-ko' : 'cai-ok'}" role="status">${esc(maj(m.err || m.texte))}</div>` : ''; }
  function refus(D, err) {
    const t = D && D.refus ? (D.texte || 'TF Buddy n’ouvre ces réglages qu’au compte du magasin : connectez-le (téléphone, PIN, code SMS).') : (D && (D.texte || D.error)) || err || 'TF Buddy ne répond pas.';
    return C.refus(maj(t), D && D.refus);
  }
  const occupe = k => st.occ === k ? ' is-busy' : '';
  const dis = () => st.occ ? ' disabled' : '';
  const tete = () => `<div class="cai-tete"><nav class="page-tabs cai-tabs" aria-label="Réglages TF Buddy">${ONGLETS.map(([k, l]) => `<button type="button" class="page-tabs__tab${k === st.onglet ? ' is-on' : ''}" data-act="onglet" data-v="${k}">${l}</button>`).join('')}</nav></div>`;
  const carte = (titre, corps, aide) => `<section class="card rgl-carte"><h3 class="rgl-h">${esc(titre)}</h3>${aide ? `<p class="cai-aide rgl-intro">${aide}</p>` : ''}${corps}</section>`;
  const appOptions = (A, choisi, vide) => (vide ? `<option value=""${choisi == null ? ' selected' : ''}>${esc(vide)}</option>` : (choisi == null ? '<option value="" selected disabled>— choisir —</option>' : ''))
    + A.map(a => `<option value="${a.id}"${a.id === choisi ? ' selected' : ''}>${esc(a.nom)}</option>`).join('');

  /* ── Appareils ──────────────────────────────────────────────────────────────────────────────── */
  function pageAppareils(D) {
    const C = D.appareils.filter(a => a.caisse);
    const choix = C.length ? `<div class="rgl-ligne"><label class="cai-champ">Caisse d’impression <select class="cai-sel" data-f="imprimante"${dis()}>${appOptions(C, st.f.imprimante)}</select></label>
      <button type="button" class="btn btn--primary${occupe('appareils')}" data-act="appareils-ok"${dis()}${st.f.imprimante == null || st.f.imprimante === D.imprimante ? ' disabled' : ''}>Enregistrer</button></div>`
      : '<p class="cai-ko rgl-p">Aucune caisse dans ce magasin : TF Buddy n’a rien sur quoi imprimer les commandes.</p>';
    const etat = D.imprimante == null ? '<p class="cai-att rgl-p">Aucune caisse choisie : les commandes en ligne ne s’impriment pas toutes seules.</p>' : '';
    const L = D.appareils.length ? `<table class="rgl-t"><thead><tr><th>Appareil</th><th>Type</th><th>Imprime</th></tr></thead><tbody>${D.appareils.map(a => `<tr><td>${esc(a.nom)}</td><td class="cai-faible">${esc(a.type)}</td><td>${a.id === D.imprimante ? 'les commandes en ligne' : '<span class="cai-faible">—</span>'}</td></tr>`).join('')}</tbody></table>`
      : '<p class="cai-faible rgl-p">Aucun appareil enregistré pour ce magasin.</p>';
    return carte('Impression automatique des commandes', etat + choix, 'Chaque nouvelle commande en ligne s’imprime sur la caisse choisie.')
      + carte('Les appareils du magasin', L, 'Les caisses et tablettes enregistrées dans TF Buddy. Un appareil s’ajoute depuis la caisse elle-même.');
  }

  /* ── Imprimante d'étiquettes ────────────────────────────────────────────────────────────────── */
  function pageEtiquettes(D) {
    const F = st.f.etiquettes || { appareil: D.appareil, reception: D.reception };
    const change = F.appareil !== D.appareil || F.reception !== D.reception;
    const etat = D.appareil == null ? '<p class="cai-att rgl-p">Aucun appareil choisi : l’impression des étiquettes est en pause.</p>'
      : `<p class="rgl-p">Les étiquettes s’impriment sur <b>${esc((D.appareils.find(a => a.id === D.appareil) || {}).nom || 'l’appareil ' + D.appareil)}</b>.</p>`;
    return carte('Imprimante des étiquettes produits', `${etat}
      <div class="rgl-ligne"><label class="cai-champ">Appareil d’impression <select class="cai-sel" data-f="etq-appareil"${dis()}>${appOptions(D.appareils, F.appareil, 'Aucun — impression en pause')}</select></label></div>
      <label class="rgl-case"><input type="checkbox" data-f="etq-reception"${F.reception ? ' checked' : ''}${dis()}> <span>Imprimer à la réception des produits de la cuisine<small class="cai-aide">Une étiquette par pièce reçue ; les produits pesés s’impriment à la main ; 1 000 étiquettes au plus par réception.</small></span></label>
      <div class="cai-acts"><button type="button" class="btn btn--primary${occupe('etiquettes')}" data-act="etiquettes-ok"${dis()}${change ? '' : ' disabled'}>Enregistrer</button></div>`,
    'TF Buddy met les étiquettes en file d’attente ; la caisse choisie (Windows, imprimante Zebra) les imprime. Rien ne s’imprime depuis ce navigateur.');
  }

  /* ── Paramètres de vente ────────────────────────────────────────────────────────────────────── */
  function pageVente(D) {
    const E = D.erreurs || {};
    let menus;
    if (!D.menus) { menus = `<p class="cai-ko rgl-p">${esc(E.menus || 'Les jours des menus n’ont pas pu être lus.')}</p>`; }
    else {
      const J = st.f.jours || D.menus.jours, change = J.join() !== D.menus.jours.join();
      menus = `<div class="rgl-jours">${JOURS.map(([n, l]) => `<label class="rgl-case rgl-jour"><input type="checkbox" data-f="jour" data-v="${n}"${J.includes(n) ? ' checked' : ''}${dis()}> ${l}</label>`).join('')}</div>
        ${J.length ? '' : '<p class="cai-att rgl-p">Aucun jour : les menus seront désactivés en caisse et sur le webshop.</p>'}
        <div class="cai-acts"><button type="button" class="btn${occupe('menus')}" data-act="menus-ok"${dis()}${change ? '' : ' disabled'}>Enregistrer</button></div>`;
    }
    let comp;
    if (!D.composes) { comp = `<p class="cai-ko rgl-p">${esc(E.composes || 'Les prix des produits composés n’ont pas pu être lus.')}</p>`; }
    else {
      const C = D.composes, P = st.f.prix || C.prix, ro = !C.peut, ordre = avertir(P);
      comp = `${C.stockPret ? '' : '<p class="cai-att rgl-p">Le stock de production n’est pas encore prêt dans TF Buddy : la vente des produits composés l’attend.</p>'}
        <div class="rgl-prix">${['L', 'XL', 'XXL'].map(t => `<label class="rgl-champ"><span class="cai-lab">${t}</span><span class="rgl-eur"><input type="text" inputmode="decimal" data-f="prix" data-v="${t}" value="${esc(P[t] == null ? '' : String(P[t]).replace('.', ','))}"${ro ? ' disabled' : dis()} aria-label="Prix ${t} TTC"> €</span></label>`).join('')}</div>
        <p class="cai-att rgl-p" data-ordre aria-live="polite"${ordre ? '' : ' hidden'}>${esc(ordre)}</p>
        ${ro ? '<p class="cai-faible rgl-p">Seul le franchisé ou un partenaire de la franchise peut changer ces prix.</p>'
          : `<div class="cai-acts"><button type="button" class="btn btn--primary${occupe('composes')}" data-act="composes-ok"${dis()}>Enregistrer</button></div>`}`;
    }
    return carte('Disponibilité des menus', menus, 'Les jours où les menus se vendent, en caisse et sur le webshop.')
      + carte('Produits composés', comp, 'Les prix TTC des produits composés, par taille, pour ce magasin.');
  }

  /** Au-delà de ce prix TTC (en €), un produit composé avertit (05/12/2026, décision 25 de l'audit complet) : 100,00 € ne dit
   *  rien, 100,01 € avertit. Un avertissement, jamais un refus : le serveur n'a pas de plafond. */
  const COMPOSE_PLAFOND = 100;
  /** Ce qu'il y a à vérifier dans les prix des produits composés, en UNE phrase ('' : rien) : l'ordre des tailles
   *  (05/12/2026, audit complet, part 9, A3), puis les tailles au-delà de COMPOSE_PLAFOND. Un avertissement, pas un refus. */
  function avertir(P) {
    const n = v => { const x = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isFinite(x) ? x : null; };
    const T = ['L', 'XL', 'XXL'], [l, xl, xxl] = T.map(t => n(P && P[t]));
    const L = [l != null && xl != null && l > xl ? 'L coûte plus que XL' : '', xl != null && xxl != null && xl > xxl ? 'XL coûte plus que XXL' : ''].filter(Boolean);
    const H = T.filter(t => { const x = n(P && P[t]); return x != null && x > COMPOSE_PLAFOND; });
    if (H.length) { L.push((H.length > 1 ? H.slice(0, -1).join(', ') + ' et ' + H[H.length - 1] + ' dépassent ' : H[0] + ' dépasse ') + COMPOSE_PLAFOND + ' €'); }
    if (!L.length) { return ''; }
    return L.join(', ') + (L.length === 1 && H.length === 1 ? ' : vérifiez le prix avant d’enregistrer.' : ' : vérifiez les prix avant d’enregistrer.');
  }

  /* ── Modèles de messages ────────────────────────────────────────────────────────────────────── */
  /** Un texte de modèle, variables mises en évidence ; le texte seul, jamais du HTML venu de TF Buddy. */
  const avecVars = t => esc(t).replace(/\[\[\s*([A-Za-z0-9_]+)\s*\]\]/g, '<span class="rgl-var">[[ $1 ]]</span>');
  /* Le complément du magasin, mis en forme (04/12/2026, audit de reprise F, E4) : un champ éditable (gras, italique,
   * souligné, listes, lien https ou mailto, couleur), comme l'éditeur du panel. Le serveur le rend nettoyé
   * (`complementHtml`, rglHtmlSur) et le nettoie encore à l'écriture ; ici, la même liste blanche (`sur`) le relit à chaque
   * frappe : le champ et l'aperçu ne portent jamais que b, strong, i, em, u, br, p, ul, ol, li, a[href https|mailto] et
   * span[style=color]. Un collage arrive en texte. L'objet, le texte et la mention du franchiseur restent du texte. */
  const GARDE = ['b', 'strong', 'i', 'em', 'u', 'p', 'ul', 'ol', 'li'], PARAG = ['div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre'];
  const OTE = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'textarea', 'select', 'button', 'input', 'form', 'img', 'video', 'audio', 'canvas', 'link', 'meta'];
  const COULEURS = [['#8D1D2C', 'Bordeaux'], ['#1c1a17', 'Noir']];
  const couleurOk = v => { v = String(v || '').trim().toLowerCase(); const m = v.match(/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/);
    return /^#([0-9a-f]{3}|[0-9a-f]{6})$/.test(v) || /^[a-z]{3,20}$/.test(v) ? v : (m && Math.max(+m[1], +m[2], +m[3]) <= 255 ? `rgb(${+m[1]}, ${+m[2]}, ${+m[3]})` : null); };
  const lienOk = v => { v = String(v || '').trim(); return !/[\s"<>\\]/.test(v) && v.length <= 500 && (/^https:\/\/[^/?#@]+/i.test(v) || /^mailto:[^@\s]+@[^@\s]+\.[^@\s]+$/i.test(v)) ? v : null; };
  /** Du HTML (le champ, ou le complément rendu par le serveur) relu par la liste blanche : {html, texte} ; `vars` : les variables en évidence. */
  function sur(h, vars) {
    const doc = new DOMParser().parseFromString('<body>' + (h || '') + '</body>', 'text/html');
    const tx = t => vars ? avecVars(t) : esc(t);
    const walk = n => Array.from(n.childNodes).map(c => {
      if (c.nodeType === 3) { return tx(c.nodeValue); }
      if (c.nodeType !== 1) { return ''; }
      const t = c.nodeName.toLowerCase();
      if (OTE.includes(t)) { return ''; }
      const d = walk(c);
      if (t === 'br') { return '<br>'; }
      if (GARDE.includes(t)) { return `<${t}>${d}</${t}>`; }
      if (PARAG.includes(t)) { return `<p>${d}</p>`; }
      if (t === 'a') { const u = lienOk(c.getAttribute('href')); return u && d ? `<a href="${esc(u)}">${d}</a>` : d; }
      if (t === 'span' || t === 'font') {
        let col = t === 'font' ? couleurOk(c.getAttribute('color')) : null;
        if (!col) { const m = (c.getAttribute('style') || '').match(/(?:^|;)\s*color\s*:\s*([^;]+)/i); col = m ? couleurOk(m[1]) : null; }
        return col && d ? `<span style="color: ${esc(col)}">${d}</span>` : d;
      }
      return d;
    }).join('');
    const html = walk(doc.body).trim();
    // Le texte, comme au serveur (rglTexteDe) : les paragraphes et les retours gardés, pour compter et contrôler.
    const tdoc = new DOMParser().parseFromString('<body>' + html.replace(/<br>/g, '\n').replace(/<\/(p|li)>/g, '\n\n') + '</body>', 'text/html');
    const texte = (tdoc.body.textContent || '').replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
    return { html: texte ? html : '', texte };
  }
  /** La saisie d'un modèle, partie de ce qui est enregistré. */
  function fModele(M) { const c = sur(M.complementHtml != null ? M.complementHtml : esc(M.complement || '')); return { cc: M.cc, cci: M.cci, complementHtml: c.html, texte: c.texte, base: c.html }; }
  const modeleChange = (M, F) => F.cc !== M.cc || F.cci !== M.cci || F.complementHtml !== F.base;
  /** Le champ du complément et sa barre (un clic garde la sélection : mousedown sans focus, voir racine). */
  function editeur(F) {
    const b = (v, l, t) => `<button type="button" class="rgl-mef-b" data-act="mef" data-v="${v}" title="${esc(t)}"${dis()}>${l}</button>`;
    return `<div class="rgl-champ rgl-large"><span class="cai-lab">Complément du magasin</span>
      <div class="rgl-mef" role="toolbar" aria-label="Mise en forme du complément">${b('bold', '<b>G</b>', 'Gras')}${b('italic', '<i>I</i>', 'Italique')}${b('underline', '<u>S</u>', 'Souligné')}
        <span class="rgl-mef-sep"></span>${b('insertUnorderedList', '• Liste', 'Liste à puces')}${b('insertOrderedList', '1. Liste', 'Liste numérotée')}
        <span class="rgl-mef-sep"></span>${b('lien', 'Lien', 'Lien (https:// ou mailto:)')}${COULEURS.map(([c, n]) => b('couleur:' + c, `<span class="rgl-mef-c" style="background:${c}"></span>${esc(n)}`, 'Texte en ' + n.toLowerCase())).join('')}
        <span class="rgl-mef-sep"></span>${b('sansforme', 'Sans mise en forme', 'Retirer la mise en forme de la sélection')}</div>
      <div class="rgl-edit" data-f="modele-complement" role="textbox" aria-multiline="true" aria-label="Complément du magasin" contenteditable="${st.occ ? 'false' : 'true'}">${F.complementHtml}</div></div>`;
  }
  function pageModeles(D) {
    const M = D.modele, F = st.f.modele || fModele(M);
    const change = modeleChange(M, F);
    const barre = `<div class="cai-barre rgl-barre"><div class="seg cai-seg" role="group" aria-label="Modèle">${Object.entries(D.types).map(([k, l]) => `<button type="button" class="${k === st.modele.type ? 'is-on' : ''}" data-act="modele-type" data-v="${k}"${dis()}>${esc(l)}</button>`).join('')}</div>
      <label class="cai-champ">Langue <select class="cai-sel" data-f="modele-langue"${dis()}>${Object.entries(D.langues).map(([k, l]) => `<option value="${k}"${k === st.modele.langue ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label></div>`;
    const form = `<section class="card rgl-carte"><h3 class="rgl-h">Ce que le magasin règle</h3>
      <label class="rgl-champ rgl-large"><span class="cai-lab">Copie (CC)</span><input type="text" data-f="modele-cc" value="${esc(F.cc)}" placeholder="adresse@exemple.be, …" autocomplete="off"${dis()}></label>
      <label class="rgl-champ rgl-large"><span class="cai-lab">Copie cachée (CCi)</span><input type="text" data-f="modele-cci" value="${esc(F.cci)}" placeholder="adresse@exemple.be, …" autocomplete="off"${dis()}></label>
      ${editeur(F)}
      <p class="cai-aide">Variables de ce modèle (un clic l’ajoute au complément, au curseur) :</p>
      <div class="rgl-vars">${M.variables.map(v => `<button type="button" class="linklike rgl-var" data-act="variable" data-v="${esc(v)}"${dis()}>[[ ${esc(v)} ]]</button>`).join(' ')}</div>
      <div class="cai-acts"><button type="button" class="btn btn--primary${occupe('modele')}" data-act="modele-ok"${dis()}${change ? '' : ' disabled'}>Enregistrer</button>
        <button type="button" class="linklike" data-act="modele-annuler"${change ? '' : ' hidden'}>annuler les changements</button></div></section>`;
    return barre + `<div class="rgl-deux">${form}${apercu(M, F)}</div>`;
  }
  /** L'aperçu du message : redessiné seul pendant la saisie (le champ où l'on tape n'est jamais remplacé). */
  function apercu(M, F) {
    return `<section class="card rgl-carte rgl-apercu"><h3 class="rgl-h">Le message</h3>
      <p class="cai-aide">L’objet, le texte et la mention du franchiseur sont fixés par le réseau.</p>
      <div class="rgl-msg"><div class="rgl-obj"><span class="cai-lab">Objet</span> ${avecVars(M.objet) || '<span class="cai-faible">—</span>'}</div>
        ${F.cc || F.cci ? `<div class="cai-faible rgl-copies">${F.cc ? 'Cc : ' + esc(F.cc) : ''}${F.cc && F.cci ? ' · ' : ''}${F.cci ? 'Cci : ' + esc(F.cci) : ''}</div>` : ''}
        <div class="rgl-corps">${avecVars(M.corps)}</div>
        ${F.complementHtml ? `<div class="rgl-corps rgl-mien">${sur(F.complementHtml, true).html}</div>` : ''}
        ${M.franchiseur ? `<div class="rgl-corps cai-faible">${avecVars(M.franchiseur)}</div>` : ''}</div></section>`;
  }
  /** Pendant la saisie d'un modèle : l'aperçu et les boutons suivent, sans redessiner le formulaire. */
  function majModele() {
    const D = st.D.modeles, F = st.f.modele; if (!D || !D.modele || !F) { return; }
    const M = D.modele, change = modeleChange(M, F);
    const a = st.el.querySelector('.rgl-apercu'); if (a) { a.outerHTML = apercu(M, F); }
    const ok = st.el.querySelector('[data-act="modele-ok"]'); if (ok) { ok.disabled = !change || !!st.occ; }
    const an = st.el.querySelector('[data-act="modele-annuler"]'); if (an) { an.hidden = !change; }
  }

  /** Le champ du complément, le curseur dedans (au bout s'il était ailleurs) ; null s'il n'est pas là ou fermé. */
  function editeurPret() {
    const t = st.el.querySelector('[data-f="modele-complement"]');
    if (!t || t.getAttribute('contenteditable') !== 'true') { return null; }
    const s = window.getSelection();
    if (!s.rangeCount || !t.contains(s.getRangeAt(0).commonAncestorContainer)) {
      t.focus(); const r = document.createRange(); r.selectNodeContents(t); r.collapse(false); s.removeAllRanges(); s.addRange(r);
    }
    return t;
  }
  /** Le champ a changé : relu par la liste blanche, gardé, l'aperçu et les boutons suivent (le champ n'est pas redessiné). */
  function complementSaisi(t) {
    const D = st.D.modeles; if (!D || !D.modele) { return; }
    const F = st.f.modele || fModele(D.modele), c = sur(t.innerHTML);
    F.complementHtml = c.html; F.texte = c.texte; st.f.modele = F; majModele();
  }
  /** Un bouton de la barre : gras, italique, souligné, listes, lien (https ou mailto), couleur, sans mise en forme. */
  function mef(v) {
    const t = editeurPret(); if (!t) { return; }
    document.execCommand('styleWithCSS', false, false);
    if (v === 'lien') {
      // La fenêtre du design system plutôt que window.prompt (05/12/2026, audit complet, part 9, D11) : la sélection du
      // texte est gardée pendant la saisie, puis rendue à l'éditeur pour poser le lien. Annuler : rien ne change.
      const s = window.getSelection(), r = s.rangeCount ? s.getRangeAt(0).cloneRange() : null;
      const demande = window.DashTfb && window.DashTfb.demander ? window.DashTfb.demander({ titre: 'Ajouter un lien', libelle: 'Adresse du lien (https://… ou mailto:…)', valeur: 'https://', ok: 'Ajouter le lien' })
        : Promise.resolve(window.prompt('Adresse du lien (https://… ou mailto:…)', 'https://'));
      demande.then(a => {
        if (a == null || !t.isConnected) { return; }
        const u = lienOk(a);
        if (!u) { st.msg = { err: 'Un lien commence par https:// (ou mailto: pour une adresse e-mail).' }; const m = st.el.querySelector('.cai-msg'); if (m) { m.outerHTML = message(); } else { t.insertAdjacentHTML('afterend', message()); } return; }
        t.focus(); if (r) { s.removeAllRanges(); s.addRange(r); }
        document.execCommand('styleWithCSS', false, false);
        document.execCommand('createLink', false, u);
        complementSaisi(t);
      });
      return;
    } else if (v.startsWith('couleur:')) { document.execCommand('foreColor', false, v.slice(8)); }
    else if (v === 'sansforme') { document.execCommand('removeFormat'); document.execCommand('unlink'); }
    else { document.execCommand(v); }
    complementSaisi(t);
  }

  /* ── Mon profil ─────────────────────────────────────────────────────────────────────────────── */
  /** La fiche du magasin dans TF Buddy, en lecture (04/12/2026, lot 4, confort 11) : ce que le serveur laisse passer
   *  (liste blanche des documents, sans la banque ni le mot de passe de la boîte mail), les lignes présentes seulement. */
  function ficheMagasin(F) {
    if (!F) { return ''; }
    const L = [['Nom', F.nom], ['Raison sociale', F.raison !== F.nom ? F.raison : ''], ['Adresse', [F.adresse, F.cpVille].filter(Boolean).join(', ')], ['TVA', F.tva], ['Téléphone', F.tel], ['Peppol', F.peppol]].filter(x => x[1]);
    return `<section class="card rgl-carte"><h3 class="rgl-h">Le magasin</h3><table class="rgl-t rgl-fiche"><tbody>${L.map(([l, v]) => `<tr><th>${l}</th><td>${esc(v)}</td></tr>`).join('')}</tbody></table>
      <p class="cai-aide">La fiche du magasin dans TF Buddy, en lecture : l’émetteur de vos factures et documents.</p></section>`;
  }
  function pageProfil(D) {
    const P = D.profil;
    const ligne = (l, v) => `<tr><th>${l}</th><td>${v ? esc(v) : '<span class="cai-faible">—</span>'}</td></tr>`;
    const q = st.compQ.trim().toLowerCase();
    const C = P.competences.filter(c => !q || [c.nom, c.categorie, c.sousCategorie].join(' ').toLowerCase().includes(q));
    const pin = st.f.pin || { actuel: '', nouveau: '', confirmation: '' };
    const pinOk = /^\d{4}$/.test(pin.actuel) && /^\d{4}$/.test(pin.nouveau) && pin.nouveau === pin.confirmation;
    return `<section class="card rgl-carte rgl-moi"><div><div class="rgl-nom">${esc(P.nom)}</div>
        <div class="cai-faible">${esc([P.magasin, P.zone, P.depuis ? 'depuis le ' + date(P.depuis) : ''].filter(Boolean).join(' · '))}</div></div></section>
      <div class="rgl-deux"><section class="card rgl-carte"><h3 class="rgl-h">Coordonnées</h3>
        <table class="rgl-t rgl-fiche"><tbody>${ligne('Prénom', P.prenom)}${ligne('Nom', P.famille)}${ligne('Nom affiché', P.affiche)}${ligne('Téléphone', P.telephone)}${ligne('E-mail', P.email)}${ligne('Zone de production', P.zone)}</tbody></table>
        <p class="cai-aide">Ces coordonnées se changent dans Mon équipe, par le franchisé.</p>
        <h3 class="rgl-h">Langue de TF Buddy</h3>
        <div class="rgl-ligne"><select class="cai-sel" data-f="langue" aria-label="Langue de TF Buddy"${dis()}>${Object.entries(D.langues).map(([k, l]) => `<option value="${k}"${k === st.f.langue ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>
          <button type="button" class="btn${occupe('langue')}" data-act="langue-ok"${dis()}${st.f.langue && st.f.langue !== P.langue ? '' : ' disabled'}>Enregistrer</button></div></section>
      <div>${ficheMagasin(D.fiche)}<section class="card rgl-carte"><h3 class="rgl-h">Changer mon PIN</h3>
        <form class="rgl-pin" data-form="pin" autocomplete="off">
          <label class="rgl-champ"><span class="cai-lab">PIN actuel</span><input type="password" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" data-f="pin" data-v="actuel" autocomplete="current-password"${dis()}></label>
          <label class="rgl-champ"><span class="cai-lab">Nouveau PIN</span><input type="password" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" data-f="pin" data-v="nouveau" autocomplete="new-password"${dis()}></label>
          <label class="rgl-champ"><span class="cai-lab">Confirmer le nouveau PIN</span><input type="password" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" data-f="pin" data-v="confirmation" autocomplete="new-password"${dis()}></label>
          <p class="cai-aide">Quatre chiffres, ni suite ni chiffres identiques. Vos autres sessions TF Buddy se ferment ; celle-ci continue.</p>
          <div class="cai-acts"><button type="submit" class="btn btn--primary${occupe('pin')}"${dis()}${pinOk ? '' : ' disabled'}>Changer le PIN</button></div></form></section></div></div>
      <section class="card rgl-carte"><h3 class="rgl-h">Mes postes</h3>${P.postes.length ? `<table class="rgl-t"><thead><tr><th>Poste</th><th>Niveau</th><th>Description</th></tr></thead><tbody>${P.postes.map(p => `<tr><td>${esc(p.nom)}</td><td>${esc(p.niveau || '—')}</td><td class="cai-faible">${esc(p.description || '—')}</td></tr>`).join('')}</tbody></table>` : '<p class="cai-faible rgl-p">Aucun poste.</p>'}</section>
      <section class="card rgl-carte"><div class="rgl-ligne rgl-entre"><h3 class="rgl-h">Mes compétences <span class="cai-faible">${P.competences.length}</span></h3>${P.competences.length > 5 ? `<input type="search" class="cai-q" data-f="comp-q" placeholder="Chercher une compétence" value="${esc(st.compQ)}">` : ''}</div>
        ${C.length ? `<table class="rgl-t"><thead><tr><th>Compétence</th><th>Catégorie</th><th>Vérification</th><th>Depuis le</th></tr></thead><tbody>${C.map(c => `<tr><td>${esc(c.nom)}</td><td>${esc(c.categorie || '—')}${c.sousCategorie ? `<div class="cai-faible">${esc(c.sousCategorie)}</div>` : ''}</td><td>${esc(c.verification || '—')}</td><td>${esc(date(c.le))}</td></tr>`).join('')}</tbody></table>` : `<p class="cai-faible rgl-p">${P.competences.length ? 'Aucune compétence ne correspond.' : 'Aucune compétence validée.'}</p>`}</section>`;
  }

  /* ── Abonnement ─────────────────────────────────────────────────────────────────────────────── */
  function pageAbonnement(D) {
    const L = D.licence;
    const bouton = L.action === 'portail' ? (L.statut === 'past_due' ? 'Régler le paiement' : 'Gérer l’abonnement') : (['expired', 'canceled', 'blocked'].includes(L.statut) ? 'Renouveler l’abonnement' : 'S’abonner');
    const jusq = L.jusquau ? (L.statut === 'trialing' ? 'essai jusqu’au ' : (L.active ? 'valable jusqu’au ' : 'valable jusqu’au ')) + date(L.jusquau) : '';
    const tuile = `<section class="card rgl-carte"><h3 class="rgl-h">TF Buddy — abonnement mensuel du magasin</h3>
      <p class="rgl-p rgl-licence"><b class="${C_LICENCE[L.statut] || 'cai-ko'}">${esc(L.statutNom)}</b>${jusq ? ` <span class="cai-faible">· ${esc(jusq)}</span>` : ''}${L.grace && !L.active ? ` <span class="cai-faible">· délai de grâce jusqu’au ${esc(date(L.grace))}</span>` : ''}</p>
      ${L.active ? '' : '<p class="cai-ko rgl-p">Accès suspendu : tant que l’abonnement n’est pas réglé, TF Buddy renvoie le panel à sa page d’abonnement.</p>'}
      <div class="cai-acts"><button type="button" class="btn btn--primary${occupe('stripe')}" data-act="abo-stripe"${dis()}>${bouton}</button>
        ${st.aboOuvert ? `<button type="button" class="btn${occupe('verifier')}" data-act="abo-verifier"${dis()}>Vérifier le paiement</button>` : ''}</div>
      <p class="cai-aide">${L.action === 'portail' ? 'Le portail de Stripe s’ouvre dans un nouvel onglet : la carte, les factures, la résiliation.' : 'Le paiement s’ouvre chez Stripe dans un nouvel onglet.'} Le dashboard ne voit jamais la carte.</p></section>`;
    const F = D.factures || [];
    const factures = D.erreurFactures ? `<p class="cai-ko rgl-p">${esc(D.erreurFactures)}</p>` : F.length ? `<table class="rgl-t"><thead><tr><th>Numéro</th><th>Date</th><th class="num">Montant</th><th>Statut</th><th></th></tr></thead><tbody>${F.map(f => `<tr><td>${esc(f.numero)}</td><td>${esc(date(f.le))}</td><td class="num">${fE(f.montant, f.devise)}</td><td class="${C_FACTURE[f.statut] || ''}">${esc(f.statutNom)}</td>
        <td class="rgl-liens">${f.pdf ? `<a href="${esc(f.pdf)}" target="_blank" rel="noopener noreferrer">PDF</a>` : ''}${f.page ? ` <a href="${esc(f.page)}" target="_blank" rel="noopener noreferrer">Voir</a>` : ''}</td></tr>`).join('')}</tbody></table>` : '<p class="cai-faible rgl-p">Aucune facture pour l’instant.</p>';
    return tuile + carte('Factures de l’abonnement', factures);
  }

  /* ── Les gestes ─────────────────────────────────────────────────────────────────────────────── */
  function aboStripe() {
    if (st.occ) { return; }
    const w = window.open('about:blank', '_blank');
    if (w) { w.opener = null; }
    st.occ = 'stripe'; st.msg = null; rendre();
    post('/dashboard/reglages/abonnement/stripe', {}).then(r => {
      if (!/^https:\/\/(checkout|billing)\.stripe\.com\//.test(r.url || '')) { throw new Error('TF Buddy n’a pas rendu une adresse chez Stripe.'); }
      if (w) { w.location.href = r.url; } else { window.open(r.url, '_blank', 'noopener'); }
      st.aboOuvert = true;
      st.msg = { texte: r.action === 'portail' ? 'Le portail de Stripe s’ouvre dans un nouvel onglet. Une fois réglé, revenez ici et vérifiez le paiement.' : 'Le paiement s’ouvre chez Stripe dans un nouvel onglet. Une fois payé, revenez ici et vérifiez le paiement.' };
    }).catch(e => { if (w) { w.close(); } st.msg = { err: e.message }; })
      .finally(() => { st.occ = null; rendre(); });
  }
  function aboVerifier(session) {
    if (st.occ) { return; }
    st.occ = 'verifier'; st.msg = null; rendre();
    post('/dashboard/reglages/abonnement/verifier', session ? { session } : {}).then(d => {
      recevoir('abonnement', d); st.msg = { texte: d.texte }; if (d.licence && d.licence.active) { st.aboOuvert = false; }
    }).catch(e => { st.msg = { err: e.message }; }).finally(() => { st.occ = null; rendre(); });
  }
  function changerPin() {
    const p = st.f.pin; if (!p || st.occ || !window.DashTfb || !window.DashTfb.changerPin) { return; }
    st.occ = 'pin'; st.msg = null; rendre();
    window.DashTfb.changerPin(st.shop, st.api, { actuel: p.actuel, nouveau: p.nouveau, confirmation: p.confirmation })
      .then(d => { st.msg = { texte: d.texte || 'PIN changé.' }; })
      .catch(e => { st.msg = { err: e.message }; if (e.expire) { st.D.profil = { refus: true, texte: 'La session TF Buddy a expiré : reconnectez le compte du magasin.' }; } })
      // Les PIN ne restent pas dans la page, réussite ou non.
      .finally(() => { st.f.pin = null; st.occ = null; rendre(); });
  }
  function geste(ev) {
    const b = ev.target.closest('[data-act]');
    if (!b || !st.el.contains(b) || b.disabled) { return; }
    const a = b.dataset.act, D = st.D[st.onglet];
    switch (a) {
      case 'onglet': if (b.dataset.v !== st.onglet) { st.onglet = b.dataset.v; st.msg = null; if (st.onOnglet) { st.onOnglet(st.onglet); } rendre(); charger(false); } break;
      case 'relire': st.D[st.onglet] = null; st.msg = null; charger(true); break;
      case 'tfb-connecter': C.connecter(() => { st.D = {}; st.msg = null; charger(true); }); break;
      case 'appareils-ok': ecrire('appareils', '/dashboard/reglages/appareils', { appareil: st.f.imprimante }, 'appareils'); break;
      case 'etiquettes-ok': ecrire('etiquettes', '/dashboard/reglages/etiquettes', st.f.etiquettes, 'etiquettes'); break;
      case 'menus-ok': ecrire('vente', '/dashboard/reglages/vente/menus', { jours: st.f.jours }, 'menus'); break;
      case 'composes-ok': ecrire('vente', '/dashboard/reglages/vente/composes', { prix: st.f.prix }, 'composes'); break;
      case 'modele-type': st.modele.type = b.dataset.v; st.D.modeles = null; st.f.modele = null; st.msg = null; charger(true); break;
      case 'modele-annuler': st.f.modele = null; rendre(); break;
      case 'modele-ok': {
        const F = st.f.modele || fModele(D.modele);
        if (F.texte.length > 4000) { st.msg = { err: 'Le complément dépasse 4000 caractères.' }; rendre(); break; }
        ecrire('modeles', '/dashboard/reglages/modeles', { type: st.modele.type, langue: st.modele.langue, cc: F.cc, cci: F.cci, complementHtml: F.complementHtml }, 'modele');
        break;
      }
      case 'variable': {
        // La variable s'insère au curseur du complément (au bout s'il n'y est pas), puis l'aperçu suit.
        const t = editeurPret(); if (!t) { break; }
        document.execCommand('insertText', false, '[[ ' + b.dataset.v + ' ]]');
        complementSaisi(t);
        break;
      }
      case 'mef': mef(b.dataset.v); break;
      case 'langue-ok': ecrire('profil', '/dashboard/reglages/profil/langue', { langue: st.f.langue }, 'langue'); break;
      case 'abo-stripe': aboStripe(); break;
      case 'abo-verifier': aboVerifier(null); break;
    }
  }
  /** Une saisie : gardée sans redessiner (le champ garde le curseur), sauf ce qui change un bouton ou l'aperçu. */
  function entree(ev) {
    const t = ev.target, f = t.dataset ? t.dataset.f : null, D = st.D[st.onglet];
    if (!f) { return; }
    if (f === 'imprimante') { st.f.imprimante = t.value ? +t.value : null; rendre(); }
    else if (f === 'etq-appareil' || f === 'etq-reception') {
      const F = st.f.etiquettes || { appareil: D.appareil, reception: D.reception };
      if (f === 'etq-appareil') { F.appareil = t.value ? +t.value : null; } else { F.reception = t.checked; }
      st.f.etiquettes = F; rendre();
    } else if (f === 'jour') {
      const n = +t.dataset.v, J = (st.f.jours || D.menus.jours).filter(x => x !== n);
      if (t.checked) { J.push(n); } J.sort((a, b) => a - b); st.f.jours = J; rendre();
    } else if (f === 'prix') {
      st.f.prix = Object.assign({}, st.f.prix || D.composes.prix, { [t.dataset.v]: t.value });
      // L'avertissement (l'ordre des tailles, A3 ; un prix au-delà de 100 €, décision 25) suit la saisie, sans redessiner.
      const o = avertir(st.f.prix), x = st.el.querySelector('[data-ordre]'); if (x) { x.textContent = o; x.hidden = !o; }
    }
    else if (f === 'modele-langue') { st.modele.langue = t.value; st.D.modeles = null; st.f.modele = null; st.msg = null; charger(true); }
    else if (f === 'modele-complement') { complementSaisi(t); }
    else if (f.startsWith('modele-')) {
      const F = st.f.modele || fModele(D.modele);
      F[f.slice(7)] = t.value; st.f.modele = F; majModele();
    } else if (f === 'langue') { st.f.langue = t.value; rendre(); }
    else if (f === 'pin') {
      st.f.pin = Object.assign({ actuel: '', nouveau: '', confirmation: '' }, st.f.pin, { [t.dataset.v]: t.value.replace(/\D/g, '').slice(0, 4) });
      const ok = /^\d{4}$/.test(st.f.pin.actuel) && /^\d{4}$/.test(st.f.pin.nouveau) && st.f.pin.nouveau === st.f.pin.confirmation;
      const bt = st.el.querySelector('[data-form="pin"] [type="submit"]'); if (bt) { bt.disabled = !ok || !!st.occ; }
    } else if (f === 'comp-q') { st.compQ = t.value; garderFocus(() => rendre()); }
  }
  /** Redessiner sans perdre le champ où l'on tape ni son curseur. */
  function garderFocus(fn) {
    const a = document.activeElement, sel = a && st.el.contains(a) && a.dataset && a.dataset.f ? `[data-f="${a.dataset.f}"]${a.dataset.v ? `[data-v="${a.dataset.v}"]` : ''}` : null;
    const p = sel && typeof a.selectionStart === 'number' ? [a.selectionStart, a.selectionEnd] : null;
    fn();
    if (sel) { const i = st.el.querySelector(sel); if (i) { i.focus(); if (p) { try { i.setSelectionRange(p[0], p[1]); } catch (e) { /* champ */ } } } }
  }

  function rendre() {
    if (!st.el) { return; }
    const o = st.onglet, D = st.D[o];
    // Les PIN ne passent jamais par un rendu : un rendu vide leurs champs (ils ne sont jamais réécrits dans la page).
    if (o === 'profil' && st.f.pin && st.occ !== 'pin') { st.f.pin = null; }
    let corps;
    if (D && D.refus) { corps = refus(D, st.err[o]); }
    else if (!D) { corps = st.err[o] ? refus(null, st.err[o]) : attente('Lecture dans TF Buddy…'); }
    else { corps = { appareils: pageAppareils, etiquettes: pageEtiquettes, vente: pageVente, modeles: pageModeles, profil: pageProfil, abonnement: pageAbonnement }[o](D); }
    st.el.innerHTML = `<div class="cai rgl">${st.lit[o] ? '<div class="cai-fil" aria-hidden="true"></div>' : ''}${tete()}${message()}${corps}</div>`;
  }

  window.DashReglages = {
    racine(shop, o) {
      o = o || {};
      st.api = o.apiBase || st.api; st.onOnglet = o.onOnglet || null;
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: {}, err: {}, lit: {}, msg: null, occ: null, f: {}, modele: { type: 'invoice', langue: 'fr' }, compQ: '', aboOuvert: false });
        st.el = document.createElement('div'); st.el.className = 'rgl-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', entree); st.el.addEventListener('input', ev => { if (ev.target.type !== 'checkbox' && ev.target.tagName !== 'SELECT') { entree(ev); } });
        st.el.addEventListener('submit', ev => { if (ev.target.dataset.form === 'pin') { ev.preventDefault(); changerPin(); } });
        // Le complément (E4) : la barre et les variables ne prennent pas le focus (la sélection reste) ; un collage ou un
        // dépôt arrive en texte, jamais en HTML venu d'ailleurs.
        st.el.addEventListener('mousedown', ev => { if (ev.target.closest('[data-act="mef"], [data-act="variable"]')) { ev.preventDefault(); } });
        st.el.addEventListener('paste', ev => { if (ev.target.closest('[data-f="modele-complement"]')) { ev.preventDefault(); document.execCommand('insertText', false, (ev.clipboardData || window.clipboardData).getData('text/plain') || ''); } });
        st.el.addEventListener('drop', ev => { if (ev.target.closest('[data-f="modele-complement"]')) { ev.preventDefault(); } });
      }
      if (o.onglet && ONGLETS.some(x => x[0] === o.onglet)) { st.onglet = o.onglet; }
      // Un modèle choisi dans la roue (Facture, Offre, …) : l'onglet s'ouvre sur lui.
      if (o.modele && o.modele !== st.modele.type) { st.modele.type = o.modele; st.D.modeles = null; st.f.modele = null; }
      rendre(); charger(false);
      // Le retour de Stripe (abonnement) : le paiement se vérifie tout seul.
      if (o.retour && st.onglet === 'abonnement') { st.aboOuvert = true; setTimeout(() => aboVerifier(o.retour.session || null), 0); }
      return st.el;
    },
    relire() { if (st.el) { st.D[st.onglet] = null; st.msg = null; charger(true); } },
    onglets: () => ONGLETS.map(x => x[0]),
  };
})();
