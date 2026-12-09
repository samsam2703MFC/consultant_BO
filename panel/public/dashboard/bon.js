/* Dashboard › Bon de commande (29/11/2026, Sam : « pour le bon de commande, faire une entrée dans le rail, spécifique pour
 * le franchisé : il choisit lui-même une ou deux langues, quels produits (du webshop), et toutes les données variables
 * nécessaires (heure de retrait…) », puis « avec le logo de la boutique, code QR vers son webshop obligatoire » ; maquette
 * panel/docs/maquettes/bon-de-commande validée).
 *
 * Le bon de la boutique, hors de tout catalogue : les produits de son webshop qu'elle coche, à ses prix, avec leurs
 * promotions ; une ou deux langues ; ses jours et heures de retrait, son délai, ses dates limites, son acompte, retrait et
 * livraison, son contact, son webshop (le QR, obligatoire), sa mention. Le Marketing le compose et l'imprime (v1.26) :
 * ce module parle à l'API du cockpit (../api/cockpit/dashboard/catalogues/bon…, /bon/produits, /conditions), qui ajoute le
 * jeton de service et relaie (src/catalogues_magasin.php). L'aperçu est la page d'impression du Marketing.
 *
 * Utilisation (dashboard.js) : DbBon.racine(shop, nomMagasin) rend l'élément du module, gardé d'un rendu à l'autre.
 */
(function () {
  'use strict';
  const API = '../api/cockpit/dashboard/catalogues';
  const SLOTS_MAX = 10;
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const prix = c => c == null ? '—' : (c / 100).toLocaleString('fr-BE', { style: 'currency', currency: 'EUR' });
  const norm = v => String(v || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

  class ErreurApi extends Error {
    constructor(statut, corps) {
      const e = (corps && corps.error) || {};
      super(typeof e === 'string' ? e : (e.message || ('Erreur ' + statut)));
      this.statut = statut; this.details = (typeof e === 'object' && Array.isArray(e.details)) ? e.details : [];
    }
  }
  function appel(methode, chemin, corps) {
    const o = { method: methode, headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (corps !== undefined) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(corps); }
    return fetch(API + chemin, o).then(r => r.text().then(t => {
      let j = null; try { j = t ? JSON.parse(t) : null; } catch (e) { j = null; }
      if (!r.ok || !j || j.success === false) { throw new ErreurApi(r.status, j || { error: { message: 'Réponse illisible du serveur (HTTP ' + r.status + ').' } }); }
      return j;
    }), () => { throw new ErreurApi(0, { error: { message: 'Le serveur du cockpit ne répond pas (réseau).' } }); });
  }

  const etats = {};
  function etat(shop) {
    if (!etats[shop]) {
      const el = document.createElement('div');
      el.className = 'bdcp';
      etats[shop] = { shop, el, nom: '', form: null, cond: null, prod: null, err: null, f: null, rech: '', ouverts: new Set(),
        doc: null, apErr: null, lien: null, lienErr: null, ap: 'fr', modifie: false, occupe: false, msg: null,
        ifr: null, pret: false, seq: 0, minuteur: null, compose: false, encore: false, prodErr: null, prodSeq: 0 };
      el.addEventListener('click', ev => clic(etats[shop], ev));
      el.addEventListener('input', ev => saisie(etats[shop], ev));
      el.addEventListener('change', ev => saisie(etats[shop], ev, true));
    }
    return etats[shop];
  }
  const qs = S => '?shop=' + encodeURIComponent(S.shop);

  /** Le brouillon de la page, tiré du bon et des conditions enregistrés. */
  function brouillon(form, c) {
    c = c || {};
    return {
      title: form.title || '', langs: (form.langs && form.langs.length ? form.langs : ['fr']).slice(), products: (form.products || []).map(Number),
      desc: form.descriptions !== false,
      slots: (c.pickupSlots || []).map(p => ({ date: p.date, from: p.from, to: p.to })),
      lv: c.minDelay ? String(c.minDelay.value) : '', lu: c.minDelay ? c.minDelay.unit : 'hours',
      dl: (c.holidayDeadlines || []).map(d => ({ for: d.for, until: d.until })),
      dp: c.depositPct != null ? String(c.depositPct) : '', pk: c.pickup !== false,
      dv: !!(c.delivery && c.delivery.enabled), rk: c.delivery && c.delivery.radiusKm != null ? String(c.delivery.radiusKm) : '',
      fee: c.delivery && c.delivery.feeCents != null ? (c.delivery.feeCents / 100).toFixed(2).replace('.', ',') : '',
      phone: (c.contact && c.contact.phone) || '', email: (c.contact && c.contact.email) || '', web: c.webshopUrl || '',
      nfr: (c.note && c.note.fr) || '', nnl: (c.note && c.note.nl) || '',
    };
  }

  /** Le titre d'une lecture qui n'a pas abouti : ce qui manque, dit tel quel. */
  const titrer = t => e => { e.titre = t; throw e; };
  function charger(S) {
    S.err = null;
    // Le bon et ses conditions d'abord (ils s'enregistrent ensemble), les produits du webshop à part : leur lecture
    // (22 à 25 s au Marketing) ne fait plus tomber toute la page ; elle a son propre « Relire » (05/12/2026, audit
    // complet, part 8, B4, A4).
    lireProduits(S);
    return Promise.all([appel('GET', '/bon' + qs(S)).catch(titrer('Le bon de commande n’a pas pu être lu')),
      appel('GET', '/conditions' + qs(S)).catch(titrer('Les conditions du bon (retrait, acompte, contact…) n’ont pas pu être lues'))])
      .then(([b, c]) => {
        S.form = b.data; S.cond = c.data; S.f = brouillon(S.form, S.cond); S.modifie = false;
        if (!S.f.langs.includes(S.ap)) { S.ap = S.f.langs[0]; }
        ouvrirCoches(S);
        lien(S); apercuBientot(S, 0);
      })
      .catch(e => { S.err = e; })
      .finally(() => rendre(S));
  }
  /** Les produits à cocher : lus dans TF Buddy à l'instant (…/bon/produits, 03/12/2026), pas la lecture gardée de Mon
   *  catalogue ; une lecture à la fois, la dernière demandée gagne. */
  function lireProduits(S) {
    const n = ++S.prodSeq;
    S.prod = null; S.prodErr = null;
    return appel('GET', '/bon/produits' + qs(S)).then(p => { if (n === S.prodSeq) { S.prod = p.data || {}; ouvrirCoches(S); } })
      .catch(e => { if (n === S.prodSeq) { S.prodErr = e; } })
      .finally(() => { if (n === S.prodSeq) { rendre(S); } });
  }
  /** Les catégories ouvertes d'abord : celles qui ont des produits cochés (quand le bon et les produits sont là). */
  function ouvrirCoches(S) {
    if (!S.f || !S.prod) { return; }
    const coches = new Set(S.f.products);
    produits(S).forEach(x => { if (coches.has(+x.id)) { S.ouverts.add(String(x.categoryId == null ? '' : x.categoryId)); } });
  }
  /* --- l'aperçu (29/11/2026, Sam : « la visualisation doit être quasi instantanée ») -----------------------------
   * Le cadre charge UNE fois la page d'impression du Marketing, en écoute (`&ecoute=1`) : il ne relit rien. À chaque
   * geste (300 ms après le dernier), le bon tel qu'il est à l'écran est composé par le Marketing sans rien enregistrer
   * (…/bon/apercu → …/order-form/previews), puis envoyé au cadre (`postMessage`, même origine).
   * Lecture directe (03/12/2026, Sam : « bon de commande : lecture directe dans les API, sans cache » ; Marketing v1.28) :
   * chaque aperçu, comme les produits à cocher (…/bon/produits) et le PDF, lit TF Buddy à l'instant. Un aperçu à la fois :
   * un geste pendant qu'il compose en relance un seul, quand il a fini (pas une lecture complète de TF Buddy par geste).
   * Resté sans réponse (09/12/2026, maquette docs/maquettes/bon-apercu-sans-reponse) : « Aperçu pas à jour — … Réessayer »
   * relance le même aperçu, sans geste ; « tel qu'il est à l'écran » ne s'écrit que sous un aperçu à jour. */
  function lien(S) {
    if (S.lien) { return; }
    S.lienErr = null;
    appel('POST', '/bon/impression' + qs(S), { lang: S.ap }).then(j => { S.lien = (j.data && j.data.url) || null; })
      .catch(e => { S.lien = null; S.lienErr = e; }).finally(() => rendreApercu(S));
  }
  function apercuBientot(S, ms) {
    clearTimeout(S.minuteur);
    S.minuteur = setTimeout(() => apercu(S), ms == null ? 300 : ms);
  }
  function apercu(S) {
    if (!S.f) { return; }
    if (S.compose) { S.encore = true; return; }
    S.encore = false;
    const n = ++S.seq;
    S.compose = true; rendreApercu(S);
    appel('POST', '/bon/apercu' + qs(S) + '&lang=' + S.ap, corpsApercu(S)).then(j => {
      if (n !== S.seq) { return; }
      S.doc = j.data; S.apErr = null;
      // Le webshop de la charte de la boutique, s'il y en a un : le champ le reprend (le QR y mène déjà), rien à retaper.
      if (S.f && !S.f.web.trim() && S.doc && S.doc.qr && S.doc.qr.url) {
        S.f.web = S.doc.qr.url;
        const w = S.el.querySelector('[data-k="web"]'), tr = w && w.closest('tr');
        if (w) { w.value = S.f.web; }
        if (tr) { tr.classList.remove('manque'); const o = tr.querySelector('.bdcp-oblig'); if (o) { o.remove(); } }
      }
      envoyer(S);
    }).catch(e => { if (n === S.seq) { S.apErr = e; } }).finally(() => {
      if (n !== S.seq) { return; }
      S.compose = false;
      if (S.encore) { apercu(S); } else { rendreApercu(S); }
    });
  }
  const origine = S => { try { return new URL(S.lien, location.href).origin; } catch (e) { return location.origin; } };
  /** Le bon composé, au cadre (s'il écoute déjà ; sinon à son signal « prêt »). */
  function envoyer(S) {
    if (S.pret && S.doc && S.ifr && S.ifr.contentWindow) { S.ifr.contentWindow.postMessage({ type: 'bdc-forms', forms: [S.doc] }, origine(S)); }
  }
  window.addEventListener('message', e => {
    if (!e.data || e.data.type !== 'bdc-pret') { return; }
    Object.keys(etats).forEach(k => {
      const S = etats[k];
      if (S.ifr && e.source === S.ifr.contentWindow && e.origin === origine(S)) {
        S.pret = true;
        e.source.postMessage({ type: 'bdc-ecoute' }, e.origin);
        envoyer(S);
      }
    });
  });
  /** Le corps de l'aperçu : le brouillon, ses lignes incomplètes ou illisibles laissées de côté (l'aperçu ne refuse rien). */
  function corpsApercu(S) {
    const [, bon, c] = corps(S);
    const ent = v => typeof v === 'number' && Number.isFinite(v) ? v : null;
    const d = c.delivery;
    return { ...bon, conditions: {
      ...c,
      minDelay: c.minDelay && ent(c.minDelay.value) !== null && c.minDelay.value >= 1 ? c.minDelay : null,
      depositPct: ent(c.depositPct) !== null && c.depositPct <= 100 ? c.depositPct : null,
      holidayDeadlines: c.holidayDeadlines.filter(x => x.for && x.until && x.until <= x.for),
      pickupSlots: c.pickupSlots.filter(x => x.date && x.from && x.to && x.to > x.from),
      pickup: c.pickup || !d.enabled,
      delivery: { enabled: d.enabled, radiusKm: ent(d.radiusKm) !== null && d.radiusKm >= 1 ? d.radiusKm : null, feeCents: ent(d.feeCents) !== null && d.feeCents >= 0 ? d.feeCents : null },
      contact: { phone: /^\+?[0-9 .\/()-]{6,}$/.test(c.contact.phone) ? c.contact.phone : '', email: /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c.contact.email) ? c.contact.email : '' },
      webshopUrl: /^https?:\/\/[^\s/]+\.[^\s]+$/i.test(c.webshopUrl) ? c.webshopUrl : '',
    } };
  }

  /* --- les données ------------------------------------------------------------------------------------------- */
  const produits = S => (S.prod && S.prod.products) || [];
  const categories = S => (S.prod && S.prod.categories) || [];
  /** Les promotions de TF Buddy qui touchent un produit (lues avec ses produits) : « −5,00 € · du 1/11 au 31/12 ». */
  function promoDe(S, p) {
    const os = ((S.prod && S.prod.offers) || []).filter(o => (o.productIds || []).some(id => +id === +p.id) || (p.categoryId != null && (o.categoryIds || []).some(id => +id === +p.categoryId)));
    return os.map(o => [o.name, o.period].filter(Boolean).join(' · ')).join(' ; ');
  }
  function groupes(S) {
    const map = new Map();
    produits(S).forEach(p => { const k = p.categoryId == null ? '' : String(p.categoryId); if (!map.has(k)) { map.set(k, []); } map.get(k).push(p); });
    const ordre = categories(S).map(c => String(c.id)).filter(k => map.has(k)).concat(Array.from(map.keys()).filter(k => !categories(S).some(c => String(c.id) === k)));
    const nom = k => { const c = categories(S).find(x => String(x.id) === k); return c ? c.name : 'Autres produits'; };
    return ordre.map(k => ({ k, nom: nom(k), items: map.get(k) }));
  }

  /* --- l'envoi ------------------------------------------------------------------------------------------------- */
  /** Les deux corps (le bon, ses conditions) ou la liste de ce qui ne va pas. */
  function corps(S) {
    const f = S.f, err = [];
    const n = v => v.trim() === '' ? null : (/^\d+$/.test(v.trim()) ? parseInt(v.trim(), 10) : NaN);
    const lv = n(f.lv), dp = n(f.dp), rk = n(f.rk);
    // Les frais : un montant entier (« 12abc » ne vaut plus 12 €) ; l'acompte : de 0 à 100 %, vérifié avant tout envoi
    // (05/12/2026, audit complet, part 8, B17, B18).
    const ft = f.fee.trim();
    const fee = ft === '' ? null : /^\d+([.,]\d{1,2})?$/.test(ft) ? Math.round(parseFloat(ft.replace(',', '.')) * 100) : NaN;
    if (Number.isNaN(lv)) { err.push('Délai : un nombre entier.'); }
    if (Number.isNaN(dp)) { err.push('Acompte : un nombre entier (0 = pas d’acompte).'); }
    else if (dp !== null && dp > 100) { err.push('Acompte : de 0 à 100 %.'); }
    if (Number.isNaN(rk)) { err.push('Rayon de livraison : un nombre de km.'); }
    if (fee !== null && (Number.isNaN(fee) || fee < 0)) { err.push('Frais de livraison : un montant en euros (ex. 3,50).'); }
    const dl = f.dl.filter(d => d.for || d.until);
    if (dl.some(d => !d.for || !d.until)) { err.push('Dates limites : chaque ligne a sa date et son dernier jour de commande.'); }
    const slots = f.slots.filter(x => x.date || x.from || x.to);
    if (slots.some(x => !x.date || !x.from || !x.to)) { err.push('Jours de retrait : chaque jour a sa date et ses heures.'); }
    if (!f.web.trim()) { err.push('Webshop (QR) : obligatoire — l’adresse du webshop de la boutique, vers laquelle mène le QR du bon.'); }
    if (!f.products.length) { err.push('Produits : cochez au moins un produit.'); }
    return [err, { title: f.title.trim(), langs: f.langs, products: f.products, descriptions: f.desc }, {
      minDelay: lv === null ? null : { value: lv, unit: f.lu }, depositPct: dp, holidayDeadlines: dl, pickup: f.pk,
      delivery: { enabled: f.dv, radiusKm: f.dv ? rk : null, feeCents: f.dv ? fee : null }, note: { fr: f.nfr.trim(), nl: f.nnl.trim() },
      pickupSlots: slots, contact: { phone: f.phone.trim(), email: f.email.trim() }, webshopUrl: f.web.trim(),
    }];
  }
  /** Les champs nommés par le Marketing dans ses refus, dits comme à l'écran (05/12/2026, audit complet, part 8, B18). */
  const CHAMPS = { title: 'Titre', langs: 'Langues', products: 'Produits', descriptions: 'Description', depositPct: 'Acompte',
    minDelay: 'Délai', holidayDeadlines: 'Dates limites', pickupSlots: 'Jours de retrait', pickup: 'Retrait', delivery: 'Livraison',
    contact: 'Contact', webshopUrl: 'Webshop (QR)', note: 'Mention' };
  const champ = c => CHAMPS[String(c).split(/[.[]/)[0]] || c;
  function enregistrer(S) {
    const [err, bon, cond] = corps(S);
    if (err.length) { S.msg = { type: 'err', liste: err }; rendre(S); return Promise.reject(new Error('invalide')); }
    S.occupe = true; S.msg = null; rendre(S);
    let bonOk = false;
    return appel('PUT', '/bon' + qs(S), bon).then(b => { bonOk = true; S.form = b.data; return appel('PUT', '/conditions' + qs(S), cond).then(c => {
      S.form = b.data; S.cond = c.data; S.f = brouillon(S.form, S.cond); S.modifie = false;
      S.msg = { type: 'ok', titre: 'Enregistré.' };
      apercuBientot(S, 0);
    }); }).catch(e => {
      // Le bon passé, ses conditions refusées : dit tel quel, la saisie reste à l'écran (B18).
      S.msg = { type: 'err', titre: (bonOk ? 'Bon enregistré, conditions refusées — ' : 'Pas enregistré — ') + e.message,
        liste: (e.details || []).map(d => (d.field ? champ(d.field) + ' : ' : '') + d.message) };
      e.dejaDit = true;
      throw e;
    }).finally(() => { S.occupe = false; rendre(S); });
  }
  /** « Télécharger le PDF » · « Imprimer » : enregistrer si besoin, puis la page d'impression du Marketing, relue dans TF Buddy. */
  function pdf(S, quoi) {
    // L'ancien message ne cache plus l'échec de ce PDF (05/12/2026, audit complet, part 8, B3).
    S.msg = null;
    const w = window.open('', '_blank');
    if (w) { try { w.document.write('<p style="font:15px system-ui;padding:24px;color:#5c5852">Préparation du bon de commande…</p>'); } catch (e) { /* rien */ } }
    const suite = () => appel('POST', '/bon/impression' + qs(S), { lang: S.f.langs[0] }).then(j => {
      const url = j.data && j.data.url;
      if (!url) { throw new ErreurApi(502, { error: { message: 'Le Marketing n’a pas rendu d’adresse d’impression.' } }); }
      const cible = url + '&bon=' + S.f.langs.join(',');
      if (w) { w.location.href = cible; } else { window.open(cible, '_blank'); }
      S.msg = { type: 'ok', titre: 'Le bon s’ouvre dans un nouvel onglet (' + S.f.langs.map(l => l.toUpperCase()).join(' + ') + ') : ' + (quoi === 'pdf' ? 'choisissez « Enregistrer au format PDF »' : 'imprimez-le') + '. Prix et promotions relus dans TF Buddy.' };
    });
    let enr = false;
    (S.modifie || !S.form || !S.form.configured ? enregistrer(S).then(() => { enr = true; return suite(); }) : suite())
      .catch(e => {
        if (w) { w.close(); }
        if (e.message !== 'invalide' && !e.dejaDit) { S.msg = { type: 'err', titre: (enr ? 'Enregistré, mais le bon ne s’est pas ouvert — ' : 'Le bon ne s’est pas ouvert — ') + e.message }; }
      })
      .finally(() => rendre(S));
  }

  /* --- les gestes ---------------------------------------------------------------------------------------------- */
  function clic(S, ev) {
    const b = ev.target.closest('[data-b]');
    if (!b || b.disabled || !S.el.contains(b)) { return; }
    const a = b.dataset.b, v = b.dataset.v, f = S.f;
    if (a === 'relire') { S.prod = null; S.form = null; S.f = null; rendre(S); charger(S); return; }
    if (a === 'apRelire') { apercu(S); return; }
    if (a === 'relireProd') { lireProduits(S); rendreTableau(S); return; }
    if (!f) { return; }
    if (a === 'prod') { const id = +v, i = f.products.indexOf(id); if (i >= 0) { f.products.splice(i, 1); } else { f.products.push(id); } S.modifie = true; }
    else if (a === 'cat') { S.ouverts.has(v) ? S.ouverts.delete(v) : S.ouverts.add(v); }
    else if (a === 'catTout') {
      const g = groupes(S).find(x => x.k === v); if (!g) { return; }
      const ids = g.items.map(p => +p.id), tous = ids.every(id => f.products.includes(id));
      f.products = tous ? f.products.filter(id => !ids.includes(id)) : f.products.concat(ids.filter(id => !f.products.includes(id)));
      S.modifie = true;
    }
    else if (a === 'aucun') { f.products = []; S.modifie = true; }
    else if (a === 'langs') { f.langs = v === 'fr+nl' ? ['fr', 'nl'] : [v]; if (!f.langs.includes(S.ap)) { S.ap = f.langs[0]; } S.modifie = true; }
    else if (a === 'ap') { S.ap = v; apercuBientot(S, 0); }
    else if (a === 'slotAjout') { if (f.slots.length < SLOTS_MAX) { const d = f.slots[f.slots.length - 1]; f.slots.push({ date: '', from: d ? d.from : '07:00', to: d ? d.to : '16:00' }); S.modifie = true; } }
    else if (a === 'slotSuppr') { f.slots.splice(+v, 1); S.modifie = true; }
    else if (a === 'dlAjout') { if (f.dl.length < 10) { f.dl.push({ for: '', until: '' }); S.modifie = true; } }
    else if (a === 'dlSuppr') { f.dl.splice(+v, 1); S.modifie = true; }
    else if (a === 'unite') { f.lu = v; S.modifie = true; }
    else if (a === 'pk') { f.pk = !f.pk; S.modifie = true; }
    else if (a === 'dv') { f.dv = !f.dv; S.modifie = true; }
    else if (a === 'desc') { f.desc = !f.desc; S.modifie = true; }
    else if (a === 'enregistrer') { enregistrer(S).catch(() => {}); return; }
    else if (a === 'pdf') { pdf(S, v); return; }
    if (['prod', 'catTout', 'aucun', 'langs', 'slotSuppr', 'dlSuppr', 'unite', 'pk', 'dv', 'desc'].includes(a)) { apercuBientot(S, 80); }
    rendre(S);
  }
  function saisie(S, ev, fin) {
    const t = ev.target, k = t.dataset && t.dataset.k;
    if (!k || !S.f) { return; }
    if (k === 'rech') { S.rech = t.value; if (fin) { return; } rendreTableau(S); return; }
    const i = t.dataset.i != null ? +t.dataset.i : null;
    if (k === 'slot') { S.f.slots[i][t.dataset.c] = t.value; }
    else if (k === 'dl') { S.f.dl[i][t.dataset.c] = t.value; }
    else { S.f[k] = t.value; }
    S.modifie = true;
    const m = S.el.querySelector('.bdcp-modif');
    if (m) { m.hidden = false; }
    apercuBientot(S);
  }

  /* --- le rendu ------------------------------------------------------------------------------------------------ */
  function tableauHtml(S) {
    // Les produits pas encore là, ou pas lus : dit dans le tableau, le reste de la page sert déjà (B4).
    if (!S.prod) {
      return '<tr><td colspan="4" class="bdcp-vide">' + (S.prodErr ? '<span class="bdcp-ko">Les produits du webshop n’ont pas pu être lus — ' + esc(S.prodErr.message) + '</span> '
        + '<button type="button" class="btn btn--sm" data-b="relireProd">Relire les produits</button>' : 'Lecture des produits du webshop dans TF Buddy (jusqu’à une demi-minute)…') + '</td></tr>';
    }
    const f = S.f, coches = new Set(f.products), q = norm(S.rech.trim());
    let h = '';
    groupes(S).forEach(g => {
      const vis = q ? g.items.filter(p => norm(p.name).includes(q)) : g.items;
      if (!vis.length) { return; }
      const n = g.items.filter(p => coches.has(+p.id)).length, ouvert = q !== '' || S.ouverts.has(g.k);
      const tous = n === g.items.length;
      h += '<tr class="cat"><td><button type="button" class="cb' + (tous ? ' on' : n ? ' mi' : '') + '" data-b="catTout" data-v="' + esc(g.k) + '" aria-label="Tout cocher : ' + esc(g.nom) + '"></button></td>'
        + '<td colspan="3"><button type="button" class="bdcp-cat" data-b="cat" data-v="' + esc(g.k) + '" aria-expanded="' + ouvert + '">' + (ouvert ? '▾' : '▸') + ' ' + esc(g.nom) + ' <span>' + n + ' / ' + g.items.length + '</span></button></td></tr>';
      if (!ouvert) { return; }
      vis.forEach(p => {
        const on = coches.has(+p.id), promo = promoDe(S, p);
        h += '<tr class="' + (on ? '' : 'off') + '"><td><button type="button" class="cb' + (on ? ' on' : '') + '" data-b="prod" data-v="' + esc(p.id) + '" role="checkbox" aria-checked="' + on + '" aria-label="' + esc(p.name) + '"></button></td>'
          + '<td>' + esc(p.name) + '</td><td class="n">' + esc(prix(p.priceCents)) + '</td><td class="promo">' + esc(promo) + '</td></tr>';
      });
    });
    return h || '<tr><td colspan="4" class="bdcp-vide">' + (q ? 'Aucun produit ne répond à « ' + esc(S.rech) + ' ».' : 'Aucun produit au webshop de la boutique.') + '</td></tr>';
  }
  function rendreTableau(S) {
    const tb = S.el.querySelector('.bdcp-prod tbody');
    if (tb) { tb.innerHTML = tableauHtml(S); } else { rendre(S); }
  }
  // Les segments et les interrupteurs du design system (.seg, .switch), plus ceux de Mon catalogue (05/12/2026, audit
  // complet, part 8, D2).
  const seg = (a, opts, on) => '<div class="seg">' + opts.map(o => '<button type="button" data-b="' + a + '" data-v="' + o[0] + '" class="' + (on === o[0] ? 'is-on' : '') + '" aria-pressed="' + (on === o[0]) + '">' + o[1] + '</button>').join('') + '</div>';
  const sw = (a, on, oui, non) => '<button type="button" class="switch bdcp-sw' + (on ? ' is-on' : '') + '" role="switch" aria-checked="' + on + '" data-b="' + a + '"><span class="switch__track" aria-hidden="true"></span><span class="switch__label">' + (on ? oui : non) + '</span></button>';
  const inp = (k, v, attrs, cls) => '<input class="bdcp-in' + (cls ? ' ' + cls : '') + '" data-k="' + k + '" value="' + esc(v) + '"' + (attrs || '') + '>';

  function rendre(S) {
    if (S.err || !S.f) {
      S.ifr = null; S.pret = false;
      S.el.innerHTML = S.err ? '<div class="cm-msg err" role="alert"><b>' + esc(S.err.titre || 'Le bon de commande n’a pas pu être lu') + '</b> — ' + esc(S.err.message) + '</div><button type="button" class="btn btn--sm" data-b="relire">↻ Relire</button>'
        : '<div class="bdcp-card"><div class="bdcp-vide">Lecture du bon et de ses conditions…</div></div>';
      return;
    }
    // Le squelette, une fois : la colonne de gauche se redessine, l'aperçu garde son cadre (il ne se recharge pas).
    if (!S.el.querySelector('.bdcp-gauche')) {
      S.ifr = null; S.pret = false;
      S.el.innerHTML = '<div class="bdcp-grid"><div class="bdcp-gauche"></div><aside class="bdcp-ap"><div class="bdcp-h" data-ap="tete"></div>'
        + '<div class="bdcp-frame" data-ap="cadre"></div><div data-ap="notes"></div></aside></div>';
    }
    const f = S.f, nb = f.products.length, total = produits(S).length, langs = f.langs.join('+');
    let h = '';
    // Les produits sur le bon.
    h += '<section class="bdcp-card"><div class="bdcp-h"><span class="k">Produits sur le bon</span><span class="sp"></span>'
      + '<input type="search" class="bdcp-in bdcp-rech" data-k="rech" placeholder="Chercher un produit" value="' + esc(S.rech) + '">'
      + seg('langs', [['fr', 'FR'], ['nl', 'NL'], ['fr+nl', 'FR + NL']], langs === 'fr,nl' || langs === 'fr+nl' ? 'fr+nl' : f.langs[0]) + '</div>'
      + '<div class="bdcp-titre"><span>Titre</span>' + inp('title', f.title, ' maxlength="120" placeholder="Bon de commande — ex. Fêtes de fin d’année"', 'w') + '</div>'
      + '<div class="bdcp-titre"><span>Description</span>' + sw('desc', f.desc, 'Avec la description du webshop', 'Sans la description') + '</div>'
      + '<div class="bdcp-defile"><table class="bdcp-t bdcp-prod"><thead><tr><th style="width:24px"></th><th>Produit</th><th class="n">Mon prix</th><th>Promotion (TF Buddy)</th></tr></thead><tbody>' + tableauHtml(S) + '</tbody></table></div>'
      + '<div class="bdcp-foot"><span>' + (S.prod ? nb + ' sur ' + total : nb + ' produit' + (nb > 1 ? 's' : '') + ' coché' + (nb > 1 ? 's' : '')) + (nb ? ' · <button type="button" class="linklike" data-b="aucun">Tout décocher</button>' : '') + '</span><span class="sp"></span><span>prix et promotions relus dans TF Buddy à chaque PDF</span></div></section>';
    // Retrait et commande.
    const slots = f.slots.map((x, i) => '<div class="bdcp-l"><input type="date" class="bdcp-in" data-k="slot" data-i="' + i + '" data-c="date" value="' + esc(x.date) + '">'
      + '<input type="time" class="bdcp-in" data-k="slot" data-i="' + i + '" data-c="from" value="' + esc(x.from) + '"> – <input type="time" class="bdcp-in" data-k="slot" data-i="' + i + '" data-c="to" value="' + esc(x.to) + '">'
      + '<button type="button" class="linklike" data-b="slotSuppr" data-v="' + i + '" aria-label="Retirer ce jour">×</button></div>').join('');
    const dls = f.dl.map((x, i) => '<div class="bdcp-l"><span>pour le</span><input type="date" class="bdcp-in" data-k="dl" data-i="' + i + '" data-c="for" value="' + esc(x.for) + '"><span>jusqu’au</span>'
      + '<input type="date" class="bdcp-in" data-k="dl" data-i="' + i + '" data-c="until" value="' + esc(x.until) + '"><button type="button" class="linklike" data-b="dlSuppr" data-v="' + i + '" aria-label="Retirer cette date">×</button></div>').join('');
    h += '<section class="bdcp-card"><div class="bdcp-h"><span class="k">Retrait et commande</span></div><table class="bdcp-t bdcp-d"><tbody>'
      + '<tr><td>Jours de retrait</td><td>' + slots + (f.slots.length < SLOTS_MAX ? '<button type="button" class="linklike" data-b="slotAjout">＋ un jour</button>' : '') + '</td></tr>'
      + '<tr><td>Commander au plus tard</td><td><div class="bdcp-l">' + inp('lv', f.lv, ' inputmode="numeric" size="3"') + seg('unite', [['hours', 'heures'], ['days', 'jours']], f.lu) + '<span>avant</span></div>' + dls
      + (f.dl.length < 10 ? '<button type="button" class="linklike" data-b="dlAjout">＋ une date limite</button>' : '') + '</td></tr>'
      + '<tr><td>Acompte</td><td><div class="bdcp-l">' + inp('dp', f.dp, ' inputmode="numeric" size="3"') + '<span>%</span></div></td></tr>'
      + '<tr><td>Retrait · livraison</td><td><div class="bdcp-l">' + sw('pk', f.pk, 'Retrait', 'Pas de retrait') + sw('dv', f.dv, 'Livraison', 'Pas de livraison')
      + (f.dv ? inp('rk', f.rk, ' inputmode="numeric" size="3"') + '<span>km · frais</span>' + inp('fee', f.fee, ' inputmode="decimal" size="5" placeholder="0,00"') + '<span>€</span>' : '') + '</div></td></tr>'
      + '<tr><td>Pour commander</td><td><div class="bdcp-l">' + inp('phone', f.phone, ' size="14" placeholder="Téléphone"') + inp('email', f.email, ' size="24" placeholder="E-mail"') + '</div></td></tr>'
      + '<tr' + (!f.web.trim() ? ' class="manque"' : '') + '><td>Webshop (QR)</td><td>' + inp('web', f.web, ' type="url" placeholder="https://… le webshop de la boutique — obligatoire"', 'w')
      + (!f.web.trim() ? '<div class="bdcp-oblig">Obligatoire : le QR du bon mène à ce webshop.</div>' : '') + '</td></tr>'
      + '<tr><td>Mention FR · NL</td><td>' + inp('nfr', f.nfr, ' maxlength="160" placeholder="FR — ex. : bûches glacées au congélateur dans l’heure"', 'w')
      + inp('nnl', f.nnl, ' maxlength="160" placeholder="NL (vide : le français)" style="margin-top:6px"', 'w') + '</td></tr></tbody></table>';
    if (S.msg) {
      h += '<div class="cm-msg ' + (S.msg.type === 'ok' ? 'ok' : 'err') + '" role="' + (S.msg.type === 'ok' ? 'status' : 'alert') + '">' + (S.msg.titre ? esc(S.msg.titre) : '')
        + (S.msg.liste && S.msg.liste.length ? '<ul>' + S.msg.liste.map(x => '<li>' + esc(x) + '</li>').join('') + '</ul>' : '') + '</div>';
    }
    const off = S.occupe ? ' disabled' : '';
    h += '<div class="bdcp-pied"><button type="button" class="btn btn--primary btn--sm" data-b="pdf" data-v="pdf"' + off + '>Télécharger le PDF</button><button type="button" class="btn btn--sm" data-b="pdf" data-v="imprimer"' + off + '>Imprimer</button>'
      + '<button type="button" class="btn btn--sm" data-b="enregistrer"' + off + '>' + (S.occupe ? 'Enregistrement…' : 'Enregistrer') + '</button>'
      + '<span class="cm-cpt bdcp-modif"' + (S.modifie ? '' : ' hidden') + '>modifications pas encore enregistrées</span><span class="sp"></span>'
      + '<span class="cm-cpt">' + f.langs.map(l => l.toUpperCase()).join(' + ') + ' · ' + f.langs.length + ' feuille' + (f.langs.length > 1 ? 's' : '') + ' A4</span></div></section>';
    S.el.querySelector('.bdcp-gauche').innerHTML = h;
    rendreApercu(S);
  }
  /** L'aperçu : la page d'impression du Marketing (son logo, son QR) dans un cadre chargé une fois ; ses notes. */
  function rendreApercu(S) {
    const tete = S.el.querySelector('[data-ap="tete"]'), cadre = S.el.querySelector('[data-ap="cadre"]'), notes = S.el.querySelector('[data-ap="notes"]');
    if (!tete || !S.f) { return; }
    tete.innerHTML = '<span class="k">Aperçu · ' + esc(S.ap.toUpperCase()) + '</span>' + (S.compose ? '<span class="bdcp-maj">mise à jour…</span>' : '') + '<span class="sp"></span>'
      + (S.f.langs.length > 1 ? seg('ap', [['fr', 'FR'], ['nl', 'NL']], S.ap) : '');
    if (S.lien && !S.ifr) {
      S.ifr = document.createElement('iframe');
      S.ifr.title = 'Aperçu du bon de commande';
      S.ifr.src = S.lien + '&bon=' + S.ap + '&imprimer=0&ecoute=1';
      cadre.innerHTML = ''; cadre.appendChild(S.ifr);
    } else if (!S.ifr) {
      cadre.innerHTML = S.lienErr ? '<div class="cm-msg err">L’aperçu n’a pas pu s’ouvrir — ' + esc(S.lienErr.message) + '</div>' : '<div class="bdcp-vide">Composition du bon…</div>';
    }
    const w = S.doc ? (S.doc.warnings || []) : [];
    notes.innerHTML = (S.doc && S.doc.qr ? '<p class="note">QR : ' + esc(S.doc.qr.host || S.doc.qr.url) + ' · logo de la boutique (charte)</p>' : '')
      + w.map(x => '<p class="note warn">' + esc(x.message) + '</p>').join('')
      + (S.apErr ? '<p class="note warn">Aperçu pas à jour — ' + esc(S.apErr.message) + ' <button type="button" class="linklike" data-b="apRelire">Réessayer</button></p>' : '')
      + (S.modifie && !S.apErr ? '<p class="note">Aperçu du bon tel qu’il est à l’écran ; « Enregistrer » le garde.</p>' : '');
  }

  window.DbBon = {
    /** L'élément du module pour ce magasin (créé à la première demande, son état gardé ensuite). */
    racine(shop, nom) {
      const S = etat(String(shop));
      S.nom = nom || '';
      if (!S.el.childNodes.length) { rendre(S); charger(S); }
      return S.el;
    },
    /** « ↻ Relire » : le bon, les conditions et les produits du webshop, relus. */
    relire(shop) {
      const S = etats[String(shop)];
      if (S && !S.occupe) { S.form = null; S.f = null; S.prod = null; rendre(S); charger(S); }
    },
  };
})();
