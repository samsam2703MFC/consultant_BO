/* L'enregistrement de la visite sur la tablette (10/12/2026, lot 3 « rapport automatique » ; conception
 * docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md §5.3 ; maquettes
 * consultant/docs/maquettes/types-visite/lot3/).
 *
 * Seulement pour une visite d'un type à rapport automatique, et seulement après l'accord du franchisé (visites.js : la carte
 * « Enregistrer la visite ? » envoie POST /visites/{id}/accord). Sans accord, ce fichier ne fait rien.
 *
 *   - Une SESSION d'enregistrement = un MediaRecorder (audio/webm;codecs=opus, repli audio/mp4) et un SEGMENT : « s », un
 *     numéro croissant gardé sur la tablette (IndexedDB, réserve `cache`, clé `enreg:<visite>`), puis 4 caractères tirés au
 *     sort, une lettre d'abord (`s1k2x9`) : deux appareils, ou une tablette qui a perdu sa réserve, n'ouvrent jamais le même
 *     segment (le serveur jetterait le son neuf comme déjà reçu). Une tablette rechargée ouvre un nouveau segment : les
 *     tranches d'un segment ne se lisent qu'ensemble (l'en-tête WebM est dans la première). Jamais « f… » (réservé au
 *     fichier déposé au bureau). Un second démarrage pendant le premier (double toucher pendant l'invite du micro) est ignoré.
 *   - start(60000) : chaque `dataavailable` est une TRANCHE (index croissant dans le segment), écrite dans IndexedDB (store
 *     `audio`, clé `<visite>|<segment>|<index>`) AVANT tout envoi : la file d'écritures JSON de visites.js ne la porte pas.
 *   - Un seul envoi à la fois, dans l'ordre (POST /visites/{id}/audio?segment=&index=, corps brut) ; la tranche est effacée
 *     de la tablette sur 200. Réseau absent ou 5xx : on réessaie plus tard (événement `online`, tranche suivante, ouverture
 *     de la page, accord arrivé). 409 (pas d'accord connu du serveur) : on s'arrête, les tranches restent, sauf celles de plus
 *     de 7 jours (l'audio ne reste pas sur l'appareil au-delà de la promesse). 404 (visite effacée) : ses tranches sont
 *     effacées de la tablette. 401, 403 : on s'arrête, tout reste. 413, 415, 422 : la tranche est écartée et dite dans la
 *     console — la renvoyer ne changerait rien.
 *   - Arrêter : la dernière tranche, puis POST /visites/{id}/audio/fin {segments: {s1: n, s2: m}} une fois les tranches
 *     parties (gardé et réessayé de même).
 *   - Le système coupe le micro (piste `ended`, `stop` ou `error` du MediaRecorder que ni Arrêter ni Pause n'ont demandés) : la
 *     dernière tranche est gardée, la session s'arrête sans fin de visite, l'écran propose « Reprendre » (un nouveau segment).
 *   - La file se lit par ses clés (getAllKeys) : compter chaque seconde ne relit pas les sons ; l'envoi lit un son à la fois.
 *
 * Global : `Enregistreur` (classe) ; `Enregistreur.configurer({api, idb})`, `Enregistreur.envoyer()`,
 * `Enregistreur.etatDe(visite)`, `Enregistreur.de(visite)`, `Enregistreur.finir(visite)`, `Enregistreur.ecouter(fn)`.
 */
(function () {
  'use strict';

  const TRANCHE_MS = 60000;
  // `s<numéro><une lettre et 3 caractères tirés au sort>` ; `s<numéro>` seul : une tranche gardée avant la revue finale.
  const RX_SEG = /^s(\d+)([a-z][a-z0-9]{3})?$/;
  // Une tranche que le serveur refuse (409) n'est pas gardée sur la tablette plus de 7 jours (visitesAudioJours).
  const GARDE_MS = 7 * 86400000;
  let API = null;            // path → URL de l'API
  let IDB = null;            // l'Idb de visites.js (store `audio`, réserve `cache`)
  let envoi = null;          // l'envoi en cours (un seul à la fois)
  let relancer = false;      // un envoi demandé pendant l'envoi en cours
  const META = {};           // visite → {n, segments {s1: nb}, envoyees, duree, fin, finAEnvoyer}
  const ACTIFS = {};         // visite → l'Enregistreur de la session en cours
  const DEMARRAGES = {};     // visite → vrai pendant qu'une session démarre (invites du micro, du partage)
  const ECOUTES = [];        // fn(visite) à chaque changement
  let enLigneEcoute = false;

  const idb = () => IDB || (window.CockpitVisites && window.CockpitVisites.Idb) || null;
  const url = p => (typeof API === 'function' ? API(p) : String(API || '').replace(/\/$/, '') + p);
  const prevenir = vid => { ECOUTES.slice().forEach(fn => { try { fn(String(vid)); } catch (e) { /* un écran fermé */ } }); };
  const cleMeta = vid => 'enreg:' + vid;

  async function meta(vid) {
    vid = String(vid);
    if (META[vid]) { return META[vid]; }
    const I = idb(); const c = I ? await I.get('cache', cleMeta(vid)) : null;
    // Lue pendant qu'une autre lecture attendait : la première gagne.
    if (!META[vid]) { META[vid] = Object.assign({ n: 0, segments: {}, envoyees: 0, duree: 0, fin: false, finAEnvoyer: false }, (c && c.val) || {}); }
    return META[vid];
  }
  function garderMeta(vid) { const I = idb(); vid = String(vid); return I && META[vid] ? I.put('cache', { quand: new Date().toISOString(), val: META[vid] }, cleMeta(vid)) : Promise.resolve(); }
  const rangSeg = s => { const m = RX_SEG.exec(s); return m ? Number(m[1]) : 1e9; };
  /** La part tirée au sort d'un nom de segment : une lettre, puis 3 lettres ou chiffres. */
  function partSegment() {
    const L = 'abcdefghijklmnopqrstuvwxyz', A = L + '0123456789';
    const x = new Uint8Array(4);
    if (window.crypto && window.crypto.getRandomValues) { window.crypto.getRandomValues(x); } else { for (let i = 0; i < 4; i++) { x[i] = Math.floor(Math.random() * 256); } }
    return L[x[0] % 26] + A[x[1] % 36] + A[x[2] % 36] + A[x[3] % 36];
  }
  /**
   * Les clés des tranches qui attendent (`<visite>|<segment>|<index>`), d'une visite ou de toutes, dans l'ordre d'envoi :
   * lues sans les sons (getAllKeys), pour compter chaque seconde et pour parcourir la file une tranche à la fois.
   */
  async function cles(vid) {
    const I = idb(); if (!I) { return []; }
    const k = await I.op('audio', 'readonly', st => vid == null ? st.getAllKeys() : st.getAllKeys(IDBKeyRange.bound(vid + '|', vid + '|\uffff')));
    return (k || []).map(String).map(c => { const x = c.split('|'); return { cle: c, visite: x[0], segment: x[1], index: Number(x[2]) }; })
      .sort((a, b) => a.visite.localeCompare(b.visite) || rangSeg(a.segment) - rangSeg(b.segment) || a.segment.localeCompare(b.segment) || a.index - b.index);
  }
  function choisirMime() {
    const MR = window.MediaRecorder; if (!MR || typeof MR.isTypeSupported !== 'function') { return ''; }
    return ['audio/webm;codecs=opus', 'audio/mp4'].find(t => MR.isTypeSupported(t)) || '';
  }
  const hms = s => { s = Math.max(0, Math.floor(s)); return Math.floor(s / 3600) + ':' + String(Math.floor(s / 60) % 60).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); };

  /**
   * Une tranche : POST brut. → 'ok' | 'reseau' (réessayer plus tard) | 'stop' (401/403 : garder, s'arrêter) | 'sans_accord'
   * (409 : garder, s'arrêter) | 'effacee' (404 : la visite n'existe plus) | 'ecarter'.
   */
  async function envoyerTranche(t) {
    let r;
    const type = String(t.mime || '').trim() || 'audio/webm';
    try {
      r = await fetch(url('/visites/' + encodeURIComponent(t.visite) + '/audio?segment=' + encodeURIComponent(t.segment) + '&index=' + t.index),
        { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': type, Accept: 'application/json' }, body: t.blob });
    } catch (e) { return 'reseau'; }
    if (r.ok) { return 'ok'; }
    if (r.status === 409) { return 'sans_accord'; }
    if (r.status === 404) { return 'effacee'; }
    if (r.status === 401 || r.status === 403) { return 'stop'; }
    if (r.status === 413 || r.status === 415 || r.status === 422) {
      let j = null; try { j = await r.json(); } catch (e) { /* sans corps */ }
      console.warn('Enregistrement : tranche ' + t.cle + ' écartée par le serveur (' + r.status + ')' + (j && j.error ? ' : ' + j.error : ''));
      return 'ecarter';
    }
    return 'reseau';
  }
  async function envoyerFin(vid, m) {
    let r;
    try {
      r = await fetch(url('/visites/' + encodeURIComponent(vid) + '/audio/fin'), { method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ segments: m.segments }) });
    } catch (e) { return 'reseau'; }
    if (r.ok) { return 'ok'; }
    if (r.status === 422) { console.warn('Enregistrement : fin refusée pour la visite ' + vid + ' (422)'); return 'ecarter'; }
    return r.status >= 500 ? 'reseau' : 'stop';
  }

  /**
   * Efface de la tablette les tranches d'une visite que `garder` désigne (lues une à une) : toutes pour une visite effacée
   * (404), celles de plus de 7 jours pour une visite que le serveur refuse (409). Une tranche gardée avant la revue finale
   * n'a pas de date : elle la reçoit maintenant, et compte ses 7 jours d'ici.
   */
  async function oublier(vid, effacer) {
    const I = idb(); if (!I) { return; }
    let n = 0;
    for (const k of await cles(vid)) {
      const t = await I.get('audio', k.cle);
      if (!t) { continue; }
      if (!t.le) { t.le = Date.now(); await I.put('audio', t); }
      if (effacer(t)) { await I.del('audio', k.cle); n++; }
    }
    if (n) {
      console.warn('Enregistrement : ' + n + ' tranche' + (n > 1 ? 's' : '') + ' de la visite ' + vid + ' effacée' + (n > 1 ? 's' : '') + ' de la tablette');
      const m = await meta(vid); if (!(await cles(vid)).length) { m.finAEnvoyer = false; } await garderMeta(vid); prevenir(vid);
    }
  }
  /** Tout ce qui attend sur la tablette, dans l'ordre, une tranche à la fois ; puis les fins. */
  async function toutEnvoyer() {
    if (!API || !idb()) { return; }
    const bloquees = {};
    for (const k of await cles()) {
      const vid = k.visite;
      if (bloquees[vid]) { continue; }
      // Le son lu au moment de l'envoyer, un seul à la fois.
      const t = await idb().get('audio', k.cle);
      if (!t) { continue; }
      const res = await envoyerTranche(t);
      if (res === 'reseau') { return; }
      if (res === 'effacee') { bloquees[vid] = true; await oublier(vid, () => true); continue; }
      if (res === 'sans_accord') { bloquees[vid] = true; await oublier(vid, x => Date.now() - x.le > GARDE_MS); continue; }
      if (res === 'stop') { bloquees[vid] = true; continue; }
      await idb().del('audio', t.cle);
      const m = await meta(vid);
      if (res === 'ok') { m.envoyees += 1; }
      await garderMeta(vid);
      prevenir(vid);
    }
    // Les fins : une visite arrêtée dont toutes les tranches sont parties.
    const reste = await cles();
    for (const vid of Object.keys(META)) {
      const m = META[vid];
      if (!m.finAEnvoyer || bloquees[vid] || reste.some(t => t.visite === vid)) { continue; }
      const res = await envoyerFin(vid, m);
      if (res === 'reseau') { return; }
      if (res === 'stop') { continue; }
      m.finAEnvoyer = false; await garderMeta(vid); prevenir(vid);
    }
  }
  function envoyer() {
    if (envoi) { relancer = true; return envoi; }
    envoi = (async () => {
      try { do { relancer = false; await toutEnvoyer(); } while (relancer); } finally { envoi = null; }
    })();
    return envoi;
  }

  class Enregistreur {
    /**
     * {visite, api?, flux?, fermer?, idb?} — `api` : la base de l'API ou une fonction path → URL ; `flux` : un MediaStream déjà
     * ouvert (la visio au bureau : le son de l'onglet et le micro mélangés, Task 6) ; `fermer` : appelée une fois quand la session
     * se ferme (arrêtée, coupée, ou l'enregistreur qui ne démarre pas) — elle ferme ce que l'appelant a ouvert pour `flux`.
     */
    constructor(o) {
      o = o || {};
      this.visite = String(o.visite);
      if (o.api) { API = o.api; }
      if (o.idb) { IDB = o.idb; }
      this.flux = o.flux || null; this.fluxAMoi = !o.flux; this.fermer = typeof o.fermer === 'function' ? o.fermer : null;
      this.rec = null; this.segment = null; this.index = 0; this.mime = '';
      this.base = 0; this.t0 = null; this.actif = false; this.enPause = false;
      this.ecr = Promise.resolve(); this.fns = []; this.tic = null;
    }
    /**
     * Ouvre le micro (ou le flux donné), un nouveau segment, et enregistre. Rend faux, sans rien ouvrir, si une session de la
     * visite enregistre déjà ou démarre (un double toucher pendant l'invite du micro).
     */
    async demarrer() {
      if (this.actif || DEMARRAGES[this.visite] || ACTIFS[this.visite]) { return false; }
      DEMARRAGES[this.visite] = true; prevenir(this.visite);
      try { await this.ouvrir(); } finally { delete DEMARRAGES[this.visite]; prevenir(this.visite); }
      return true;
    }
    async ouvrir() {
      if (!window.MediaRecorder) { throw new Error('pas d’enregistrement sur cet appareil'); }
      if (!this.flux) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { throw new Error('pas de micro sur cet appareil'); }
        this.flux = await navigator.mediaDevices.getUserMedia({ audio: true });
      }
      const m = await meta(this.visite);
      // Le segment n'est compté qu'une fois l'enregistreur parti : un MediaRecorder qui refuse de naître (ou de démarrer) ne
      // laisse pas un segment vide derrière lui, et le micro ouvert pour lui se referme.
      this.segment = 's' + (m.n + 1) + partSegment(); this.index = 0;
      this.mime = choisirMime();
      try {
        this.rec = new MediaRecorder(this.flux, this.mime ? { mimeType: this.mime } : undefined);
      } catch (e) { this.lacher(); throw e; }
      this.mime = this.rec.mimeType || this.mime || 'audio/webm';
      this.rec.addEventListener('dataavailable', e => { this.ecr = this.ecr.then(() => this.tranche(e.data)); });
      // Le système coupe le micro (appel, autre application, iPad mis en veille) : l'enregistreur s'arrête, sans fin de visite.
      this._arret = false;
      this.rec.addEventListener('stop', () => { if (!this._arret) { this.coupe(); } });
      this.rec.addEventListener('error', () => { if (!this._arret) { this.coupe(); } });
      const pistes = this.flux && this.flux.getTracks ? this.flux.getTracks() : [];
      pistes.forEach(pt => { if (pt && pt.addEventListener) { pt.addEventListener('ended', () => { if (!this._arret) { this.coupe(); } }); } });
      try { this.rec.start(TRANCHE_MS); } catch (e) { this._arret = true; this.rec = null; this.lacher(); throw e; }
      m.n += 1; m.fin = false; m.finAEnvoyer = false; m.segments[this.segment] = 0;
      this.base = m.duree || 0;
      this.actif = true; this.enPause = false; this.t0 = Date.now();
      ACTIFS[this.visite] = this;
      this.tic = setInterval(() => this.changer(), 1000);
      await garderMeta(this.visite);
      this.changer();
    }
    /** Une tranche : gardée sur la tablette, puis envoyée. */
    async tranche(blob) {
      if (!blob || !blob.size) { return; }
      const index = this.index++;
      const t = { cle: this.visite + '|' + this.segment + '|' + index, visite: this.visite, segment: this.segment, index, mime: blob.type || this.mime, blob, le: Date.now() };
      const garde = await idb().put('audio', t);
      const m = await meta(this.visite);
      m.segments[this.segment] = Math.max(m.segments[this.segment] || 0, index + 1);
      m.duree = this.duree();
      // La tablette n'a pas pu la garder (plus de place) : elle part tout de suite, sinon elle est perdue — dit dans la console.
      if (garde == null) {
        const res = await envoyerTranche(t);
        if (res === 'ok') { m.envoyees += 1; } else { console.warn('Enregistrement : tranche ' + t.cle + ' ni gardée ni envoyée (' + res + ')'); }
      }
      await garderMeta(this.visite);
      this.changer();
      envoyer();
    }
    duree() { return this.base + (this.t0 ? (Date.now() - this.t0) / 1000 : 0); }
    pause() {
      if (!this.actif || this.enPause || !this.rec) { return; }
      try { this.rec.pause(); } catch (e) { /* déjà arrêté */ }
      this.base = this.duree(); this.t0 = null; this.enPause = true;
      meta(this.visite).then(m => { m.duree = this.base; return garderMeta(this.visite); });
      this.changer();
    }
    reprendre() {
      if (!this.actif || !this.enPause || !this.rec) { return; }
      try { this.rec.resume(); } catch (e) { /* déjà arrêté */ }
      this.t0 = Date.now(); this.enPause = false;
      this.changer();
    }
    /** Le flux lâché : le micro ouvert ici arrêté, ce que l'appelant a ouvert fermé (`fermer`, une seule fois). */
    lacher() {
      if (this.fluxAMoi && this.flux && this.flux.getTracks) { this.flux.getTracks().forEach(t => { try { t.stop(); } catch (e) { /* fermé */ } }); this.flux = null; }
      const f = this.fermer; this.fermer = null;
      if (f) { try { f(); } catch (e) { /* déjà fermé */ } }
    }
    /** Fermer la session : la dernière tranche gardée, le micro fermé, plus d'instance active. */
    async clore() {
      const r = this.rec;
      if (r && r.state !== 'inactive') { await new Promise(ok => { r.addEventListener('stop', () => ok(), { once: true }); try { r.stop(); } catch (e) { ok(); } }); }
      await this.ecr;
      this.base = this.duree(); this.t0 = null; this.actif = false; this.enPause = false;
      clearInterval(this.tic); this.tic = null;
      this.lacher();
      if (ACTIFS[this.visite] === this) { delete ACTIFS[this.visite]; }
      const m = await meta(this.visite);
      m.duree = this.base;
      return m;
    }
    /**
     * Arrêté par le système (piste terminée, `stop` ou `error` que ni arreter() ni pause() n'ont demandés) : les tranches
     * restent et partent, la fin n'est pas dite ; l'écran propose « Reprendre », qui ouvre un nouveau segment.
     */
    async coupe() {
      if (this._arret || !this.actif) { return; }
      this._arret = true;
      await this.clore();
      await garderMeta(this.visite);
      this.changer();
      envoyer();
    }
    /** La dernière tranche, le micro fermé, puis la fin envoyée (dès que les tranches sont parties). */
    async arreter() {
      this._arret = true;
      // clore() n'attend le `stop` que d'un enregistreur encore actif : arrêter pendant que le système coupe (le `stop` déjà
      // parti, coupe() en cours) se termine quand même, et la fin part.
      const m = await this.clore();
      m.fin = true; m.finAEnvoyer = true;
      await garderMeta(this.visite);
      this.changer();
      await envoyer();
    }
    etat() {
      const m = META[this.visite] || { envoyees: 0 };
      return { duree: this.duree(), envoyees: m.envoyees, enAttente: this._attente || 0, actif: this.actif, enPause: this.enPause, fin: !!m.fin };
    }
    onChange(fn) { this.fns.push(fn); return () => { this.fns = this.fns.filter(x => x !== fn); }; }
    changer() { this.fns.slice().forEach(fn => { try { fn(this.etat()); } catch (e) { /* écran fermé */ } }); prevenir(this.visite); }

    /* --- sans instance : l'écran, l'ouverture de la page, la fin de visite ---------------------------------------- */
    static configurer(o) {
      o = o || {};
      if (o.api) { API = o.api; }
      if (o.idb) { IDB = o.idb; }
      if (!enLigneEcoute) { enLigneEcoute = true; window.addEventListener('online', () => envoyer()); }
      return envoyer();
    }
    static envoyer() { return envoyer(); }
    static de(vid) { return ACTIFS[String(vid)] || null; }
    /** Une session de la visite démarre (invites du micro, du partage) : un second démarrage est ignoré. */
    static demarre(vid) { return !!DEMARRAGES[String(vid)]; }
    /** Les visites dont une session enregistre (ou est en pause) sur cette tablette. */
    static actifs() { return Object.keys(ACTIFS); }
    static ecouter(fn) { ECOUTES.push(fn); return () => { const i = ECOUTES.indexOf(fn); if (i >= 0) { ECOUTES.splice(i, 1); } }; }
    /** L'état d'une visite : celui de la session en cours, sinon ce que la tablette a gardé. `segments` : 0 sans rien enregistré. */
    static async etatDe(vid) {
      vid = String(vid);
      const m = await meta(vid); const n = (await cles(vid)).length; const a = ACTIFS[vid];
      if (a) { a._attente = n; }
      return { duree: a ? a.duree() : m.duree, envoyees: m.envoyees, enAttente: n, actif: !!a, enPause: a ? a.enPause : false, fin: !!m.fin, segments: m.n };
    }
    /** La visite se termine : la session en cours s'arrête ; sinon, une fin pas encore dite part. */
    static async finir(vid) {
      vid = String(vid);
      if (ACTIFS[vid]) { return ACTIFS[vid].arreter(); }
      const m = await meta(vid);
      if (m.n > 0 && !m.fin) { m.fin = true; m.finAEnvoyer = true; await garderMeta(vid); prevenir(vid); }
      return envoyer();
    }
  }
  Enregistreur.hms = hms;
  window.Enregistreur = Enregistreur;
})();
