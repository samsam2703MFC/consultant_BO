/* Le Suivi franchisé (12/12/2026) — l'écran « Réglages » (#reglages), deux onglets :
 *
 * #reglages?onglet=etapes[&etape=<rang>] — les étapes d'après la signature (Paramètres → Étapes du parcours du CRM,
 *   réécrites ici ; <rang> : l'étape dépliée d'office). La liste : glisser par la poignée ⋮⋮ pour réordonner (↑ ↓ au
 *   clavier) ; « ＋ Étape » ; ✕ demande confirmation et nomme les dossiers posés sur l'étape (ils passent à la suivante).
 *   Une étape dépliée : nom, couleur de phase (#rrggbb ; ↺ = le vert par défaut), « Qui s'en occupe » (l'équipe, GET
 *   /equipe), « À cocher » (libellé, type, requise, ordre ; 20 au plus), délai minimum (nombre, jours / mois, compté depuis
 *   la signature, l'étape précédente ou une étape antérieure — par son id : delaiDepuisId), envois (objet, e-mail, SMS et
 *   son compteur ; les variables s'insèrent au curseur), annexes (dépôt, langue en colonne fixe de 150 px, voir, retirer ;
 *   « pas de version NL » quand des annexes sont réservées à une langue sans version néerlandaise). Rien n'est écrit avant
 *   « Enregistrer les étapes » (un seul PUT /etapes, la liste complète) ; un refus 422 dit sa raison sur le champ. Les
 *   annexes s'enregistrent au geste (POST /etapes/{id}/fichiers, PUT|DELETE /etapes/fichiers/{fid}) : elles s'attachent à
 *   une étape déjà enregistrée.
 *
 * #reglages?onglet=regles — les règles d'étape (GET /guides → regles ; PUT /guides/regles au clic) : formation, examen,
 *   examen théorique, ouverture, équipe ; libellés repris du CRM (VueGuides.tsx), l'étape visée nommée d'après la règle
 *   du serveur (sf_quoi_guides).
 *
 * Pas de reprise du CRM ici (Ruling 4) ; le modèle du countdown vit dans « Countdown et tâches » (#taches?modele=1).
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;
  const $ = id => document.getElementById(id);

  const REFUS = {
    nom: 'Le nom de l’étape manque (160 caractères au plus).', couleur: 'Couleur illisible (#rrggbb).', jalons: 'Vingt cases au plus.',
    jalon: 'Une case n’a pas de libellé (120 caractères au plus) ou son type est inconnu.', delaiMin: 'Délai illisible.', delaiUnite: 'Unité inconnue.',
    delai_depuis: 'Le délai compte depuis la signature, l’étape précédente ou une étape placée avant celle-ci.', owners: 'Liste illisible.',
    mailObjet: 'Objet trop long (255 caractères au plus).', mailCorps: 'Texte illisible.', smsCorps: 'Texte illisible.',
    id: 'Une étape n’existe plus : rechargez l’écran.', etapes: 'Il faut au moins une étape.', lang: 'Langue inconnue.',
    taille: 'Annexe trop lourde : 8 Mo au plus.', fichier: 'Aucun fichier reçu.', type: 'Seuls les PDF, JPEG et PNG sont acceptés.',
    introuvable: 'Cette étape ou cette annexe n’existe plus : rechargez l’écran.',
  };
  const dire = e => SF.dire(e, REFUS);
  // Le champ de l'écran qui porte un refus 422 du serveur.
  const CHAMP = { nom: 'nom', couleur: 'couleur', jalons: 'jalons', jalon: 'jalons', delaiMin: 'delai', delaiUnite: 'delai', delai_depuis: 'depuis',
    owners: 'owners', mailObjet: 'objet', mailCorps: 'mail', smsCorps: 'sms' };
  const VARIABLES = ['{prenom}', '{nom}', '{ville}', '{etape}', '{date}', '{ouverture}', '{lien_app}', '{pin}', '{moi}'];
  const LANGS = [['', 'Toutes les langues'], ['fr', 'Français'], ['nl', 'Néerlandais'], ['en', 'Anglais']];
  const NOM_LANGUE = { fr: 'français', nl: 'néerlandais', en: 'anglais' };
  const JALONS_MAX = 20;
  const FICHIER_MAX = 8 * 1024 * 1024;
  const VERT = '#3f7a52';   // la couleur par défaut d'une étape (le vert de la phase Formation, SF.teinte)
  // Les colonnes fixes de la liste [clé, en-tête, largeur] ; le nom prend le reste.
  const COLS = [['qui', 'Qui', 170], ['cases', 'À cocher', 96], ['delai', 'Délai', 110], ['envois', 'Envois', 100], ['pj', 'Annexes', 104],
    ['dos', 'Dossiers', 96]];
  const larg = k => COLS.find(c => c[0] === k)[2];
  const cel = (k, html, titre) => `<span class="sf-c" style="width:${larg(k)}px"${titre ? ` title="${esc(titre)}"` : ''}>${html}</span>`;
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const mut = t => `<span class="sf-mut">${esc(t)}</span>`;
  const ONGLETS = [['etapes', 'Étapes après la signature'], ['regles', 'Règles d’étape']];

  let S = null;   // l'état de l'onglet Étapes affiché (null ailleurs)
  let N = 0;      // les clés locales des étapes (une étape neuve n'a pas d'id)

  /* --- l'état : les étapes lues, ce qui part au PUT -------------------------------------------------------------- */
  function depuisLu(e) { return e.delaiDepuisId === -1 ? -1 : e.delaiDepuisId > 0 ? +e.delaiDepuisId : null; }
  function etapeLue(e) {
    return {
      cle: 'e' + (++N), id: +e.id, nom: String(e.nom || ''), couleur: String(e.couleur || ''),
      jalons: (e.jalons || []).map(j => ({ k: String(j.k || ''), label: String(j.label || ''), type: String(j.type || 'case'), requis: !!j.requis })),
      delaiMin: e.delaiMin > 0 ? +e.delaiMin : null, delaiUnite: e.delaiUnite === 'mois' ? 'mois' : 'jours', delaiDepuisId: depuisLu(e),
      owners: (e.owners || []).map(String), mailObjet: String(e.mailObjet || ''), mailCorps: String(e.mailCorps || ''), smsCorps: String(e.smsCorps || ''),
      fichiers: (e.fichiers || []).map(f => ({ id: +f.id, nom: String(f.nom || ''), lang: String(f.lang || ''), taille: +f.taille || 0 })),
    };
  }
  /** Le corps de PUT /etapes : la liste complète, dans l'ordre affiché. */
  function corps(etapes) {
    return {
      etapes: etapes.map(e => ({
        id: e.id || null, nom: e.nom.trim(), couleur: e.couleur, delaiMin: e.delaiMin, delaiUnite: e.delaiUnite, delaiDepuisId: e.delaiDepuisId,
        jalons: e.jalons.map(j => ({ k: j.k, label: j.label.trim(), type: j.type, requis: !!j.requis })),
        owners: e.owners, mailObjet: e.mailObjet, mailCorps: e.mailCorps, smsCorps: e.smsCorps,
      })),
    };
  }
  const change = () => !!S && JSON.stringify(corps(S.etapes)) !== S.base;
  const etape = cle => S.etapes.find(e => e.cle === cle);
  const indexDe = cle => S.etapes.findIndex(e => e.cle === cle);
  /** L'index de la référence d'un délai dans la liste affichée (-1 : la signature ; null : l'étape précédente ; -2 : absente). */
  function refIndex(e) {
    if (e.delaiDepuisId === null || e.delaiDepuisId === -1) return e.delaiDepuisId;
    const i = S.etapes.findIndex(x => x.id === e.delaiDepuisId);
    return i < 0 ? -2 : i;
  }
  /** La référence d'un délai est-elle valable (la signature, l'étape précédente, une étape placée AVANT) ? */
  const refOk = (e, i) => { const r = refIndex(e); return r === null || r === -1 || (r >= 0 && r < i); };
  /** Les dossiers en cours posés sur une étape enregistrée (par son id ; GET /dossiers?filtre=tous, sans les arrêtés). */
  const dossiersSur = e => (e.id && S.dossiers[e.id]) || [];
  /** Les langues sans version quand des annexes sont réservées à une langue (la règle tr_annexes_langue : la française part
   *  à défaut ; sans elle, aucune annexe réservée). */
  function manques(fichiers) {
    const res = new Set(fichiers.map(f => f.lang).filter(Boolean));
    if (!res.size) return [];
    return ['fr', 'nl', 'en'].filter(l => !res.has(l)).map(l => ({ l, repli: l !== 'fr' && res.has('fr') }));
  }

  /* --- la liste --------------------------------------------------------------------------------------------------- */
  const unite = (n, u) => n + ' ' + (u === 'mois' ? 'mois' : n > 1 ? 'jours' : 'jour');
  function depuisTexte(e, i) {
    const r = refIndex(e);
    if (r === -1 || (r === null && i === 0)) return 'la signature du contrat';
    if (r === null) return 'l’étape précédente';
    if (r === -2) return 'une étape retirée';
    return `l’étape ${r + 1} « ${S.etapes[r].nom} »`;
  }
  function resume(e, i) {
    const t = SF.teinte(e.couleur);
    const nCases = e.jalons.length;
    const nReq = e.jalons.filter(j => j.requis).length;
    const envois = [e.mailObjet.trim() || e.mailCorps.trim() ? 'E-mail' : '', e.smsCorps.trim() ? 'SMS' : ''].filter(Boolean).join(' · ');
    const pj = e.fichiers.length;
    const ma = manques(e.fichiers);
    const dos = dossiersSur(e);
    const ok = refOk(e, i);
    return `<span class="sf-rg-poi" role="button" tabindex="0" title="Glisser pour réordonner (flèches ↑ ↓ au clavier)" aria-label="Déplacer l’étape « ${esc(e.nom)} »">⋮⋮</span>`
      + `<span class="sf-c sf-rg-n"><span class="sf-etape" style="background:${t.fond};color:${t.texte}"><span class="sf-etape__n">${i + 1}</span></span></span>`
      + `<span class="sf-c--reste sf-rg-nom"><span class="sf-nom">${esc(e.nom.trim() || 'Sans nom')}</span>${e.id ? '' : ' <span class="sf-petit sf-or">nouvelle</span>'}</span>`
      + cel('qui', e.owners.length ? `<span class="sf-rg-tronque">${esc(e.owners.join(' · '))}</span>` : mut('—'), e.owners.join(' · '))
      + cel('cases', nCases ? esc(pluriel(nCases, 'case', 'cases')) + (nReq ? ` <span class="sf-mut sf-petit">· ${nReq} req.</span>` : '') : mut('—'),
        e.jalons.map(j => j.label + (j.requis ? ' (requise)' : '')).join('\n'))
      + cel('delai', e.delaiMin ? `<span class="${ok ? '' : 'sf-rg-ko'}">${esc(unite(e.delaiMin, e.delaiUnite))}</span>` : mut('—'),
        e.delaiMin ? (ok ? 'Compté depuis ' + depuisTexte(e, i) : 'Le délai compte depuis une étape placée après celle-ci') : '')
      + cel('envois', envois ? esc(envois) : mut('—'))
      + cel('pj', pj ? esc(pluriel(pj, 'annexe', 'annexes')) + (ma.length ? ` <span class="sf-or">${SF.trait('alerte')}</span>` : '') : mut('—'),
        ma.length ? ma.map(m => 'Pas de version en ' + NOM_LANGUE[m.l]).join(' · ') : '')
      + cel('dos', dos.length ? esc(pluriel(dos.length, 'dossier', 'dossiers')) : mut('—'), dos.join('\n'))
      + `<span class="sf-rg-act"><button type="button" class="btn btn--icon btn--ghost" data-a="plier" data-cle="${e.cle}" aria-expanded="${S.ouvertes.has(e.cle)}" `
      + `aria-label="${S.ouvertes.has(e.cle) ? 'Replier' : 'Déplier'} l’étape « ${esc(e.nom)} »">${S.ouvertes.has(e.cle) ? '⌃' : '⌄'}</button>`
      + `<button type="button" class="btn btn--icon btn--ghost" data-a="retirer" data-cle="${e.cle}"${S.etapes.length < 2 ? ' disabled title="Il faut au moins une étape."' : ''} aria-label="Retirer l’étape « ${esc(e.nom)} »">✕</button></span>`;
  }
  function bloc(e, i) {
    return `<div class="sf-rg-e${S.ouvertes.has(e.cle) ? ' is-ouverte' : ''}" data-cle="${e.cle}"><div class="sf-ligne sf-rg-l" data-cle="${e.cle}">${resume(e, i)}</div>`
      + (S.ouvertes.has(e.cle) ? editeur(e, i) : '') + '</div>';
  }
  /** Redessine le résumé d'une étape (sa ligne) sans toucher à son éditeur : un champ en cours de saisie reste tel quel. */
  function majLigne(cle) {
    const l = document.querySelector(`.sf-rg-l[data-cle="${cle}"]`);
    if (l) l.innerHTML = resume(etape(cle), indexDe(cle));
    majBarre();
  }

  /* --- l'éditeur d'une étape ------------------------------------------------------------------------------------ */
  const err = (cle, champ) => (S.err && S.err.cle === cle && S.err.champ === champ ? `<p class="error sf-rg-err" role="alert">${esc(S.err.msg)}</p>` : '');
  const id = (cle, f, n) => `rg-${f}-${cle}${n === undefined ? '' : '-' + n}`;
  function editeur(e, i) {
    const c = e.cle;
    const t = SF.teinte(e.couleur);
    const equipe = (S.equipe || []).slice();
    e.owners.forEach(o => { if (!equipe.includes(o)) equipe.push(o); });
    const qui = equipe.length ? equipe.map(n => {
      const on = e.owners.includes(n);
      return `<button type="button" class="sf-rg-qui${on ? ' is-on' : ''}" data-a="qui" data-cle="${c}" data-n="${esc(n)}" aria-pressed="${on}"`
        + `${(S.equipe || []).includes(n) ? '' : ' title="Ne fait plus partie de l’équipe."'}>${esc(n)}</button>`;
    }).join('') : S.equipe === null ? '<span class="sf-rg-ko sf-petit">L’équipe n’a pas pu être lue : rechargez l’écran.</span>' : mut('Personne dans l’équipe.');
    // « Compté depuis » : la signature, l'étape précédente, une étape enregistrée placée avant (par son id).
    const r = refIndex(e);
    const opts = [['', i === 0 ? 'La signature du contrat' : 'L’étape précédente']];
    if (i > 0 || e.delaiDepuisId === -1) opts.push(['-1', 'La signature du contrat']);
    S.etapes.slice(0, i).forEach((x, j) => { if (x.id) opts.push([String(x.id), `Étape ${j + 1} · ${x.nom}`]); });
    const val = e.delaiDepuisId === null ? '' : String(e.delaiDepuisId);
    if (!opts.some(o => o[0] === val)) opts.push([val, r === -2 ? 'Une étape retirée' : `Étape ${r + 1} · ${S.etapes[r].nom} (placée après)`]);
    const types = S.types.map(x => [x.type, x.label + (x.auto ? ' (auto)' : '')]);
    const jalons = e.jalons.map((j, n) => `<div class="sf-rg-j" data-j="${n}">`
      + `<span class="sf-rg-ord"><button type="button" class="btn btn--icon btn--ghost" data-a="jmonte" data-cle="${c}" data-j="${n}"${n === 0 ? ' disabled' : ''} aria-label="Monter la case « ${esc(j.label)} »">↑</button>`
      + `<button type="button" class="btn btn--icon btn--ghost" data-a="jdescend" data-cle="${c}" data-j="${n}"${n === e.jalons.length - 1 ? ' disabled' : ''} aria-label="Descendre la case « ${esc(j.label)} »">↓</button></span>`
      + `<input type="text" class="sf-rg-jl" id="${id(c, 'jl', n)}" data-f="jl" data-cle="${c}" data-j="${n}" maxlength="120" value="${esc(j.label)}" aria-label="Libellé de la case ${n + 1}" placeholder="Libellé">`
      + `<select class="sf-rg-jt" data-f="jt" data-cle="${c}" data-j="${n}" aria-label="Type de la case ${n + 1}">${types.map(([v, l]) => `<option value="${esc(v)}"${v === j.type ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select>`
      + `<label class="sf-ap-chk sf-rg-jr"><input type="checkbox" data-f="jr" data-cle="${c}" data-j="${n}"${j.requis ? ' checked' : ''}> Requise</label>`
      + `<button type="button" class="sf-cs-x" data-a="jx" data-cle="${c}" data-j="${n}" title="Retirer la case" aria-label="Retirer la case « ${esc(j.label)} »">✕</button></div>`).join('');
    const sms = SF.coutSms(e.smsCorps);
    const ma = manques(e.fichiers);
    const pjs = e.fichiers.map(f => `<div class="sf-rg-pj">`
      + `<a class="sf-rg-pj-n" href="${esc(SF.url('/etapes/fichiers/' + f.id))}" target="_blank" rel="noopener" title="Voir l’annexe">${SF.trait('voir')}<span>${esc(f.nom)}</span></a>`
      + `<span class="sf-c sf-petit sf-mut" style="width:64px">${esc(Math.max(1, Math.round(f.taille / 1024)) + ' Ko')}</span>`
      + `<span class="sf-c" style="width:150px"><select data-c="pjlang" data-cle="${c}" data-fid="${f.id}" aria-label="Langue de « ${esc(f.nom)} »">${LANGS.map(([v, l]) =>
        `<option value="${v}"${v === f.lang ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></span>`
      + `<button type="button" class="sf-cs-x" data-a="pjx" data-cle="${c}" data-fid="${f.id}" title="Retirer l’annexe" aria-label="Retirer « ${esc(f.nom)} »">✕</button></div>`).join('');
    return `<div class="sf-rg-ed">`
      + `<div class="sf-rg-g sf-rg-g--haut"><div>`
      + `<h3 class="sf-rg-h">L’étape</h3>`
      + `<label class="sf-d-champ" for="${id(c, 'nom')}"><span>Nom</span><input type="text" id="${id(c, 'nom')}" data-f="nom" data-cle="${c}" maxlength="160" value="${esc(e.nom)}"></label>${err(c, 'nom')}`
      + `<div class="sf-d-champ"><span>Couleur de phase</span><span class="sf-rg-coul"><input type="color" id="${id(c, 'couleur')}" data-f="couleur" data-cle="${c}" value="${esc(t.texte.startsWith('#') ? t.texte : VERT)}" aria-label="Couleur de phase">`
      + `<span class="sf-etape sf-rg-apercu" style="background:${t.fond};color:${t.texte}">${esc(e.nom.trim() || 'Étape')}</span>`
      + (e.couleur ? `<button type="button" class="btn btn--sm btn--ghost" data-a="coulx" data-cle="${c}" title="Revenir au vert par défaut">↺ Par défaut</button>` : '')
      + `</span></div>${err(c, 'couleur')}`
      + `<h3 class="sf-rg-h">Qui s’en occupe</h3><div class="sf-rg-quis">${qui}</div>${err(c, 'owners')}`
      + `<h3 class="sf-rg-h">Délai minimum</h3><div class="sf-rg-delai">`
      + `<label class="sf-d-champ" for="${id(c, 'dm')}"><span>Durée</span><input type="number" id="${id(c, 'dm')}" min="0" max="365" step="1" data-f="dm" data-cle="${c}" value="${e.delaiMin || ''}" placeholder="—"></label>`
      + `<label class="sf-d-champ" for="${id(c, 'du')}"><span>Unité</span><select id="${id(c, 'du')}" data-f="du" data-cle="${c}"><option value="jours"${e.delaiUnite === 'jours' ? ' selected' : ''}>jours</option><option value="mois"${e.delaiUnite === 'mois' ? ' selected' : ''}>mois</option></select></label>`
      + `<label class="sf-d-champ sf-rg-depuis" for="${id(c, 'depuis')}"><span>Compté depuis</span><select id="${id(c, 'depuis')}" data-f="depuis" data-cle="${c}">${opts.map(([v, l]) =>
        `<option value="${esc(v)}"${v === val ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label></div>`
      + err(c, 'delai') + (refOk(e, i) ? err(c, 'depuis') : `<p class="error sf-rg-err" role="alert">${esc(S.err && S.err.cle === c && S.err.champ === 'depuis' ? S.err.msg : REFUS.delai_depuis)}</p>`)
      + `</div><div>`
      + `<h3 class="sf-rg-h">À cocher <i>${e.jalons.length} / ${JALONS_MAX}</i></h3>`
      + (jalons || `<p class="sf-mut sf-petit sf-rg-rien">Aucune case.</p>`) + err(c, 'jalons')
      + `<button type="button" class="btn btn--sm sf-rg-plus" data-a="jplus" data-cle="${c}"${e.jalons.length >= JALONS_MAX ? ' disabled title="Vingt cases au plus."' : ''}>＋ Case</button>`
      + `</div></div>`
      + `<h3 class="sf-rg-h">Envois</h3><div class="sf-rg-g">`
      + `<div><label class="sf-d-champ" for="${id(c, 'objet')}"><span>Objet de l’e-mail</span><input type="text" id="${id(c, 'objet')}" data-f="objet" data-cle="${c}" maxlength="255" value="${esc(e.mailObjet)}"></label>${err(c, 'objet')}`
      + `<label class="sf-d-champ" for="${id(c, 'mail')}"><span>E-mail</span><textarea id="${id(c, 'mail')}" data-f="mail" data-cle="${c}" rows="8">${esc(e.mailCorps)}</textarea></label>${err(c, 'mail')}</div>`
      + `<div><label class="sf-d-champ" for="${id(c, 'sms')}"><span>SMS <i class="sf-rg-cpt" id="${id(c, 'smsn')}">${esc(compteur(sms))}</i></span><textarea id="${id(c, 'sms')}" data-f="sms" data-cle="${c}" rows="4">${esc(e.smsCorps)}</textarea></label>${err(c, 'sms')}`
      + `<div class="sf-rg-vars" title="Insérer au curseur, dans le dernier champ d’envoi choisi">${VARIABLES.map(v => `<button type="button" class="sf-rg-var" data-a="var" data-cle="${c}" data-v="${esc(v)}">${esc(v)}</button>`).join('')}</div></div>`
      + `</div>`
      + `<h3 class="sf-rg-h">Annexes</h3>`
      + (ma.length ? `<p class="sf-or sf-petit sf-rg-manque">${SF.trait('alerte')}${esc(ma.map(m => 'pas de version ' + m.l.toUpperCase() + (m.repli ? ' (la française partira)' : ' (aucune annexe réservée ne partira)')).join(' · '))}</p>` : '')
      + (pjs || (e.id ? `<p class="sf-mut sf-petit sf-rg-rien">Aucune annexe.</p>` : ''))
      + `<input type="file" hidden accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-c="pjdepot" data-cle="${c}" id="${id(c, 'fichier')}">`
      + `<button type="button" class="btn btn--sm sf-rg-plus" data-a="pjajout" data-cle="${c}"${e.id && !S.depot ? '' : ` disabled title="${e.id ? 'Un dépôt est en cours.' : 'Enregistrez d’abord les étapes : une annexe s’attache à une étape enregistrée.'}"`}>`
      + `${S.depot === c ? 'Dépôt…' : '＋ Déposer une annexe'}</button>`
      + `</div>`;
  }
  const compteur = s => s.n ? `${s.n} caractère${s.n > 1 ? 's' : ''} · ${pluriel(s.parts, 'SMS', 'SMS')}${s.unicode ? ' (accents hors GSM)' : ''}` : '';

  /* --- le rendu de l'onglet -------------------------------------------------------------------------------------- */
  function entete() {
    const ong = `<div class="seg" role="tablist">${ONGLETS.map(([k, l]) => `<button type="button" class="${k === 'etapes' ? 'is-on' : ''}" data-a="aller" data-v="reglages?onglet=${k}" aria-pressed="${k === 'etapes'}">${esc(l)}</button>`).join('')}</div>`;
    SF.entete('Suivi franchisé', 'Réglages', ong
      + `<a class="btn" href="${SF.lien('taches', { modele: 1 })}">Modèle du countdown ›</a>`
      + `<button type="button" class="btn" id="rg-annuler" data-a="annuler">Annuler</button>`
      + `<button type="button" class="btn btn--primary" id="rg-enreg" data-a="enregistrer">Enregistrer les étapes</button>`);
    majBarre();
  }
  function majBarre() {
    const ch = change();
    const a = $('rg-annuler'), b = $('rg-enreg');
    if (a) a.disabled = !ch || !!S.envoi;
    if (b) { b.disabled = !ch || !!S.envoi; b.classList.toggle('is-busy', !!S.envoi); }
  }
  function rendre(focus) {
    const tete = `<div class="sf-tete"><span class="sf-rg-poi" aria-hidden="true"></span><span class="sf-c sf-rg-n">N°</span><span class="sf-c--reste">Étape</span>`
      + COLS.map(([k, l]) => cel(k, esc(l))).join('') + '<span class="sf-rg-act"></span></div>';
    $('page').innerHTML = `<section class="card sf-rg">${tete}<div id="rg-lignes">${S.etapes.map(bloc).join('')}</div>`
      + `<div class="sf-rg-pied"><button type="button" class="btn btn--sm" data-a="plus">＋ Étape</button></div></section>`;
    majBarre();
    if (focus) { const el = document.querySelector(focus); if (el) el.focus(); }
  }

  /** Lit les étapes (ou prend `lu` : la réponse de PUT /etapes, la même forme), l'équipe (sauf `equipe` déjà lue) et les
   *  dossiers en cours posés sur chaque étape ; rend l'état de l'onglet, null si l'écran a changé entre-temps. `ouvertes` =
   *  les ids des étapes à déplier. */
  function lire(g, ouvertes, lu, equipe) {
    return Promise.all([lu ? Promise.resolve(lu) : SF.api('GET', '/etapes'), equipe ? Promise.resolve(null) : SF.api('GET', '/equipe').catch(() => null),
      SF.api('GET', '/dossiers?filtre=tous').catch(() => null)])
      .then(([r, eq, l]) => {
        if (!SF.encore(g)) return null;
        const dossiers = {};
        const ids = (r.etapes || []).map(e => +e.id);
        ((l && l.dossiers) || []).forEach(d => { const i = d.etape ? +d.etape.i : -1; if (ids[i]) (dossiers[ids[i]] = dossiers[ids[i]] || []).push(d.nom); });
        if (l) SF.compteurs(l.compteurs);
        const etapes = (r.etapes || []).map(etapeLue);
        return { etapes, base: JSON.stringify(corps(etapes)), types: r.types || [],
          equipe: equipe || (eq ? (eq.equipe || []).map(x => String(x.nom || '')).filter(Boolean) : null),   // null : pas lue
          dossiers, ouvertes: new Set(ouvertes ? etapes.filter(e => ouvertes.has(e.id)).map(e => e.cle) : []), err: null, envoi: false, depot: null, dernier: null };
      });
  }

  /* --- les gestes ----------------------------------------------------------------------------------------------- */
  function deplacer(cle, sens) {
    const a = indexDe(cle), b = a + sens;
    if (a < 0 || b < 0 || b >= S.etapes.length) return;
    const [x] = S.etapes.splice(a, 1);
    S.etapes.splice(b, 0, x);
    rendre(`.sf-rg-l[data-cle="${cle}"] .sf-rg-poi`);
  }
  function retirer(b) {
    const e = etape(b.dataset.cle);
    if (!e || S.etapes.length < 2) return;
    const dos = dossiersSur(e);
    SF.confirmer(`Retirer l’étape « ${e.nom.trim() || 'Sans nom'} » ?`
      + (dos.length ? ` ${pluriel(dos.length, 'Le dossier posé', 'Les dossiers posés')} sur elle ${dos.length > 1 ? 'passeront' : 'passera'} à l’étape suivante : ${dos.join(', ')}.` : '')
      + ' Rien n’est écrit avant « Enregistrer les étapes ».', { ok: 'Retirer', danger: true }).then(oui => {
      if (!oui || !S || !etape(e.cle)) return;
      S.etapes = S.etapes.filter(x => x !== e);
      // Une étape dont le délai comptait depuis elle compte depuis l'étape précédente (ce que fait le serveur d'une référence retirée).
      S.etapes.forEach(x => { if (e.id && x.delaiDepuisId === e.id) x.delaiDepuisId = null; });
      S.ouvertes.delete(e.cle);
      if (S.err && S.err.cle === e.cle) S.err = null;
      rendre();
    });
  }
  function plus() {
    const e = etapeLue({ id: 0, nom: 'Nouvelle étape', delaiUnite: 'jours' });
    e.id = null;
    S.etapes.push(e);
    S.ouvertes.add(e.cle);
    rendre(`#${id(e.cle, 'nom')}`);
    const n = $(id(e.cle, 'nom'));
    if (n) n.select();
  }
  /** Contrôle avant l'envoi (les refus que le serveur ferait) : [cle, champ, message] du premier, sinon null. */
  function controle() {
    for (let i = 0; i < S.etapes.length; i++) {
      const e = S.etapes[i];
      if (!e.nom.trim() || e.nom.trim().length > 160) return [e.cle, 'nom', REFUS.nom];
      if (e.jalons.some(j => !j.label.trim())) return [e.cle, 'jalons', 'Une case n’a pas de libellé.'];
      if (!refOk(e, i)) return [e.cle, 'depuis', REFUS.delai_depuis];
    }
    return null;
  }
  function montrerErreur(cle, champ, msg, jalon) {
    S.err = { cle, champ, msg, jalon };
    S.ouvertes.add(cle);
    rendre();
    const el = document.querySelector(`.sf-rg-e[data-cle="${cle}"] .sf-rg-err`);
    if (el) el.scrollIntoView({ block: 'center' });
    const f = { nom: 'nom', jalons: 'jl', depuis: 'depuis', delai: 'dm', objet: 'objet', mail: 'mail', sms: 'sms', couleur: 'couleur' }[champ];
    const champEl = f && (document.querySelector(`[data-f="${f}"][data-cle="${cle}"]${S.err.jalon !== undefined && f === 'jl' ? `[data-j="${S.err.jalon}"]` : ''}`)
      || document.querySelector(`[data-f="${f}"][data-cle="${cle}"]`));
    if (champEl) champEl.focus();
  }
  function enregistrer() {
    if (!S || S.envoi || !change()) return;
    const k = controle();
    if (k) { montrerErreur(...k); return; }
    const avant = S;
    const ouvertes = new Set([...S.ouvertes].map(c => indexDe(c)).filter(i => i >= 0));
    S.envoi = true;
    S.err = null;
    majBarre();
    const g = SF.gen();
    SF.api('PUT', '/etapes', corps(S.etapes)).then(r => {
      if (!SF.encore(g) || S !== avant) return;
      // La réponse = la lecture de GET /etapes, dans l'ordre envoyé (les étapes neuves ont leur id) : l'état en repart, les
      // étapes dépliées le restent (par leur rang) ; seuls les dossiers posés sur chaque étape sont relus.
      const ids = new Set((r.etapes || []).map(e => +e.id).filter((x, i) => ouvertes.has(i)));
      return lire(g, ids, r, avant.equipe).then(n => {
        if (!n || S !== avant) return;
        S = n;
        rendre();
        SF.toast('Étapes enregistrées' + (r.deplaces ? ` · ${pluriel(r.deplaces, 'dossier suit', 'dossiers suivent')} le nouvel ordre` : '') + '.');
      });
    }, e => {
      if (S !== avant) return;
      S.envoi = false;
      const i = e.data && Number.isInteger(e.data.index) ? e.data.index : -1;
      if (e.status === 422 && CHAMP[e.code] && S.etapes[i]) montrerErreur(S.etapes[i].cle, CHAMP[e.code], dire(e), e.data.jalon);
      else { majBarre(); SF.toast('Étapes non enregistrées : ' + dire(e), true); }
    });
  }

  // Les annexes (au geste) : la liste de l'étape suit, le reste de l'écran (les saisies) est gardé.
  function deposer(inp) {
    const e = etape(inp.dataset.cle);
    const f = inp.files && inp.files[0];
    inp.value = '';
    if (!e || !e.id || !f) return;
    if (f.size > FICHIER_MAX) { SF.toast('Annexe non déposée : 8 Mo au plus.', true); return; }
    const fd = new FormData();
    fd.append('lang', '');
    fd.append('fichier', f, f.name);
    S.depot = e.cle;
    const avant = S;
    rendre();
    SF.api('POST', `/etapes/${e.id}/fichiers`, fd).then(r => {
      if (S !== avant) return;
      S.depot = null;
      e.fichiers.push({ id: +r.fichier.id, nom: String(r.fichier.nom), lang: String(r.fichier.lang || ''), taille: +r.fichier.taille || 0 });
      rendre();
      SF.toast('Annexe déposée.');
    }, x => { if (S !== avant) return; S.depot = null; rendre(); SF.toast('Annexe non déposée : ' + dire(x), true); });
  }
  function langue(sel) {
    const e = etape(sel.dataset.cle);
    const f = e && e.fichiers.find(x => x.id === +sel.dataset.fid);
    if (!f) return;
    const avant = f.lang;
    sel.disabled = true;
    SF.api('PUT', '/etapes/fichiers/' + f.id, { lang: sel.value }).then(r => {
      f.lang = String(r.fichier.lang || '');
      if (S && etape(e.cle) === e) { rendre(); SF.toast('Langue de l’annexe enregistrée.'); }
    }, x => { f.lang = avant; if (sel.isConnected) { sel.value = avant; sel.disabled = false; } SF.toast('Langue non enregistrée : ' + dire(x), true); });
  }
  function retirerPj(b) {
    const e = etape(b.dataset.cle);
    const f = e && e.fichiers.find(x => x.id === +b.dataset.fid);
    if (!f) return;
    SF.confirmer(`Retirer l’annexe « ${f.nom} » de l’étape « ${e.nom.trim()} » ?`, { ok: 'Retirer', danger: true }).then(oui => {
      if (!oui) return;
      return SF.api('DELETE', '/etapes/fichiers/' + f.id).then(() => {
        e.fichiers = e.fichiers.filter(x => x !== f);
        if (S && etape(e.cle) === e) rendre();
        SF.toast('Annexe retirée.');
      }, x => SF.toast('Annexe non retirée : ' + dire(x), true));
    });
  }
  /** Insère une variable au curseur du dernier champ d'envoi choisi de l'étape (sinon à la fin de l'e-mail). */
  function variable(b) {
    const c = b.dataset.cle;
    const d = S.dernier && S.dernier.cle === c && S.dernier.el.isConnected ? S.dernier.el : $(id(c, 'mail'));
    if (!d) return;
    const v = b.dataset.v;
    const a = d.selectionStart == null ? d.value.length : d.selectionStart;
    const z = d.selectionEnd == null ? a : d.selectionEnd;
    d.value = d.value.slice(0, a) + v + d.value.slice(z);
    d.focus();
    d.setSelectionRange(a + v.length, a + v.length);
    saisie(d);
  }

  /** Une saisie : l'état suit, seule la ligne (le résumé) est redessinée — jamais le champ en cours. */
  function saisie(el) {
    if (!S || !el.dataset || !el.dataset.f) return;
    const e = etape(el.dataset.cle);
    if (!e) return;
    const f = el.dataset.f;
    const j = el.dataset.j === undefined ? -1 : +el.dataset.j;
    if (f === 'nom') { e.nom = el.value; const ap = el.closest('.sf-rg-ed').querySelector('.sf-rg-apercu'); if (ap) ap.textContent = e.nom.trim() || 'Étape'; }
    else if (f === 'couleur') {
      e.couleur = String(el.value || '').toLowerCase();
      const t = SF.teinte(e.couleur);
      const ap = el.closest('.sf-rg-ed').querySelector('.sf-rg-apercu');
      if (ap) { ap.style.background = t.fond; ap.style.color = t.texte; }
    }
    else if (f === 'dm') { const n = parseInt(el.value, 10); e.delaiMin = n > 0 ? Math.min(365, n) : null; }
    else if (f === 'objet') e.mailObjet = el.value;
    else if (f === 'mail') e.mailCorps = el.value;
    else if (f === 'sms') { e.smsCorps = el.value; const n = $(id(e.cle, 'smsn')); if (n) n.textContent = compteur(SF.coutSms(el.value)); }
    else if (f === 'jl' && e.jalons[j]) e.jalons[j].label = el.value;
    else return;
    if (S.err && S.err.cle === e.cle) {   // la raison d'un refus disparaît quand on corrige son champ
      const champ = { nom: 'nom', couleur: 'couleur', dm: 'delai', objet: 'objet', mail: 'mail', sms: 'sms', jl: 'jalons' }[f];
      if (champ === S.err.champ) { const p = el.closest('.sf-rg-ed').querySelectorAll('.sf-rg-err'); p.forEach(x => x.remove()); S.err = null; }
    }
    majLigne(e.cle);
  }
  /** Un choix (liste, case) : l'état suit ; un choix qui change la forme de l'éditeur le redessine. */
  function choix(el) {
    if (!S || !el.dataset || !el.dataset.f) return;
    const e = etape(el.dataset.cle);
    if (!e) return;
    const f = el.dataset.f;
    const j = el.dataset.j === undefined ? -1 : +el.dataset.j;
    if (f === 'du') e.delaiUnite = el.value === 'mois' ? 'mois' : 'jours';
    else if (f === 'depuis') { e.delaiDepuisId = el.value === '' ? null : +el.value; if (S.err && S.err.cle === e.cle && S.err.champ === 'depuis') S.err = null; rendre(`#${id(e.cle, 'depuis')}`); return; }
    else if (f === 'jt' && e.jalons[j]) e.jalons[j].type = el.value;
    else if (f === 'jr' && e.jalons[j]) e.jalons[j].requis = el.checked;
    else return;
    majLigne(e.cle);
  }
  document.addEventListener('input', ev => {
    const el = ev.target;
    if (S && el.closest && el.closest('.sf-rg') && !['du', 'depuis', 'jt', 'jr'].includes(el.dataset.f)) saisie(el);
  });
  document.addEventListener('change', ev => {
    const el = ev.target;
    if (S && el.closest && el.closest('.sf-rg') && ['du', 'depuis', 'jt', 'jr'].includes(el.dataset.f)) choix(el);
  });
  document.addEventListener('focusin', ev => {
    const el = ev.target;
    if (S && el.dataset && ['objet', 'mail', 'sms'].includes(el.dataset.f)) S.dernier = { cle: el.dataset.cle, el };
  });
  // Les boutons de variables ne prennent pas le focus : le curseur reste dans le champ choisi.
  document.addEventListener('mousedown', ev => { if (S && ev.target.closest && ev.target.closest('.sf-rg-var')) ev.preventDefault(); });

  /* --- glisser pour réordonner : la poignée ⋮⋮ ; le bloc n'est « draggable » que le temps du geste ------------------- */
  let TIRE = null;
  document.addEventListener('mousedown', e => {
    const p = S && e.target.closest && e.target.closest('.sf-rg-l .sf-rg-poi');
    if (p) p.closest('.sf-rg-e').draggable = true;
  });
  document.addEventListener('mouseup', () => { document.querySelectorAll('.sf-rg-e[draggable="true"]').forEach(x => { x.draggable = false; }); });
  document.addEventListener('dragstart', e => {
    const b = S && e.target.closest && e.target.closest('.sf-rg-e');
    if (!b || !b.draggable) return;
    TIRE = b.dataset.cle;
    b.classList.add('is-tire');
    if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', TIRE); }
  });
  document.addEventListener('dragend', e => {
    const b = e.target.closest && e.target.closest('.sf-rg-e');
    TIRE = null;
    if (b) { b.draggable = false; b.classList.remove('is-tire'); }
    document.querySelectorAll('.sf-rg-e.is-cible').forEach(x => x.classList.remove('is-cible'));
  });
  document.addEventListener('dragover', e => {
    const b = TIRE !== null && e.target.closest && e.target.closest('.sf-rg-e');
    if (!b) return;
    e.preventDefault();
    document.querySelectorAll('.sf-rg-e.is-cible').forEach(x => { if (x !== b) x.classList.remove('is-cible'); });
    b.classList.add('is-cible');
  });
  document.addEventListener('drop', e => {
    const b = TIRE !== null && e.target.closest && e.target.closest('.sf-rg-e');
    const de = TIRE;
    TIRE = null;
    if (!b || !S) return;
    e.preventDefault();
    const a = indexDe(de), c = indexDe(b.dataset.cle);
    if (a < 0 || c < 0 || a === c) return;
    const [x] = S.etapes.splice(a, 1);
    S.etapes.splice(c, 0, x);
    rendre();
  });
  document.addEventListener('keydown', e => {
    const p = S && e.target.closest && e.target.closest('.sf-rg-l .sf-rg-poi');
    if (!p || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
    e.preventDefault();
    deplacer(p.closest('.sf-rg-e').dataset.cle, e.key === 'ArrowUp' ? -1 : 1);
  });

  /* --- l'onglet Étapes ------------------------------------------------------------------------------------------- */
  function ongletEtapes(params) {
    S = null;
    const g = SF.gen();
    return lire(g).then(n => {
      if (!n) return;
      S = n;
      const rang = parseInt(params.get('etape') || '', 10);   // #reglages?onglet=etapes&etape=2 : la 2e étape dépliée
      if (S.etapes[rang - 1]) S.ouvertes.add(S.etapes[rang - 1].cle);
      SF.retenir(change);
      entete();
      rendre();
      SF.ACT = {
        plier: b => { const c = b.dataset.cle; if (S.ouvertes.has(c)) S.ouvertes.delete(c); else S.ouvertes.add(c); rendre(`[data-a="plier"][data-cle="${c}"]`); },
        retirer, plus, enregistrer,
        annuler: () => SF.confirmer('Annuler les changements ? Les étapes reviennent à ce qui est enregistré.', { ok: 'Annuler les changements', danger: true }).then(oui => {
          if (!oui || !S) return;
          const ouv = new Set(S.etapes.filter(e => S.ouvertes.has(e.cle) && e.id).map(e => e.id));
          const g2 = SF.gen();
          return lire(g2, ouv).then(m => { if (m) { S = m; rendre(); } });
        }),
        qui: b => {
          const e = etape(b.dataset.cle);
          if (!e) return;
          const nom = b.dataset.n;
          e.owners = e.owners.includes(nom) ? e.owners.filter(x => x !== nom) : e.owners.concat([nom]);
          b.classList.toggle('is-on', e.owners.includes(nom));
          b.setAttribute('aria-pressed', String(e.owners.includes(nom)));
          majLigne(e.cle);
        },
        coulx: b => { const e = etape(b.dataset.cle); if (e) { e.couleur = ''; rendre(`#${id(e.cle, 'couleur')}`); } },
        jplus: b => {
          const e = etape(b.dataset.cle);
          if (!e || e.jalons.length >= JALONS_MAX) return;
          e.jalons.push({ k: '', label: '', type: 'case', requis: false });
          rendre(`#${id(e.cle, 'jl', e.jalons.length - 1)}`);
        },
        jx: b => { const e = etape(b.dataset.cle); if (e) { e.jalons.splice(+b.dataset.j, 1); rendre(); } },
        jmonte: b => bouger(b, -1), jdescend: b => bouger(b, 1),
        var: variable,
        pjajout: b => { const inp = $(id(b.dataset.cle, 'fichier')); if (inp) inp.click(); },
        pjdepot: deposer, pjlang: langue, pjx: retirerPj,
      };
    });
  }
  function bouger(b, sens) {
    const e = etape(b.dataset.cle);
    const a = +b.dataset.j, c = a + sens;
    if (!e || c < 0 || c >= e.jalons.length) return;
    const [x] = e.jalons.splice(a, 1);
    e.jalons.splice(c, 0, x);
    rendre(`[data-a="${sens < 0 ? 'jmonte' : 'jdescend'}"][data-cle="${e.cle}"][data-j="${c}"]`);
  }

  /* --- l'onglet Règles d'étape ------------------------------------------------------------------------------------- */
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, '');
  /** La règle d'étape qui s'applique à l'étape i (la règle du serveur, sf_quoi_guides). */
  function quoi(etapes, i) {
    const n = plat(etapes[i].nom);
    if (/\bexamen\b|\bjournee test\b/.test(n)) return 'examen';
    if (/^\s*ouverture\b/.test(n)) return 'ouverture';
    const j = etapes.findIndex(e => /\bformation\b/.test(plat(e.nom)));
    return j === i ? 'formation' : null;
  }
  function ongletRegles() {
    S = null;
    const g = SF.gen();
    return Promise.all([SF.api('GET', '/guides'), SF.api('GET', '/etapes')]).then(([gd, et]) => {
      if (!SF.encore(g)) return;
      const etapes = et.etapes || [];
      const nom = k => { const i = etapes.findIndex((e, j) => quoi(etapes, j) === k); return i < 0 ? null : `Étape ${i + 1} « ${etapes[i].nom} »`; };
      const exam = nom('examen'), form = nom('formation'), ouv = nom('ouverture');
      const R = [
        ['formation', form || 'Étape « Formation »', 'la valider exige chaque bloc de formation d’avant l’ouverture validé et signé par son formateur, ses compétences bloquantes réussies', !form],
        ['examen', exam || 'Étape « Journée test & examen »', 'la valider exige le bloc 10 « Mise en route · examen » validé et signé, ses compétences bloquantes réussies', !exam],
        ['theorique', exam || 'Étape « Journée test & examen »', 'la valider exige aussi l’examen théorique réussi (questions du portail de formation, passé dans l’application du candidat)', !exam],
        ['ouverture', ouv || 'Étape « Ouverture »', 'grisée tant que l’attestation de fin de formation n’est pas délivrée (toutes les compétences bloquantes réussies)', !ouv],
        ['equipe', 'Équipe formée', 'l’ouverture attend aussi que chaque collaborateur ait validé son plan de formation', !ouv],
      ];
      let regles = Object.assign({}, gd.regles || {});
      const ong = `<div class="seg" role="tablist">${ONGLETS.map(([k, l]) => `<button type="button" class="${k === 'regles' ? 'is-on' : ''}" data-a="aller" data-v="reglages?onglet=${k}" aria-pressed="${k === 'regles'}">${esc(l)}</button>`).join('')}</div>`;
      SF.entete('Suivi franchisé', 'Réglages', ong + `<a class="btn" href="${SF.lien('taches', { modele: 1 })}">Modèle du countdown ›</a>`);
      const ligne = ([k, titre, texte, manque]) => {
        const on = regles[k] !== false;
        return `<button type="button" class="switch sf-rg-regle${on ? ' is-on' : ''}" data-a="regle" data-k="${k}" aria-pressed="${on}" title="${on ? 'Règle active' : 'Règle éteinte'}">`
          + `<span class="switch__track" aria-hidden="true"></span><span class="sf-rg-regle-x"><span class="switch__label">${esc(titre)}</span>`
          + `<span class="switch__hint">${esc(texte)}</span>`
          + (manque ? `<span class="sf-or sf-petit sf-rg-regle-m">${SF.trait('alerte')}Aucune étape de ce nom dans « Étapes après la signature » : la règle ne s’applique à aucune étape.</span>` : '')
          + '</span></button>';
      };
      const dessiner = () => { $('page').innerHTML = `<section class="card sf-rg-regles"><h2>Règles du parcours</h2><div class="sf-rg-regles-l">${R.map(ligne).join('')}</div></section>`; };
      dessiner();
      SF.ACT.regle = b => {
        if (b.disabled) return;
        const k = b.dataset.k;
        const val = regles[k] === false;
        b.disabled = true;
        b.classList.add('is-busy');
        SF.api('PUT', '/guides/regles', { [k]: val }).then(r => {
          if (!SF.encore(g)) return;
          regles = Object.assign({}, r.regles || regles);
          dessiner();
          const x = document.querySelector(`[data-a="regle"][data-k="${k}"]`);
          if (x) x.focus();
          SF.toast(`Règle ${regles[k] !== false ? 'activée' : 'éteinte'}.`);
        }, e => {
          if (b.isConnected) { b.disabled = false; b.classList.remove('is-busy'); }
          SF.toast('Règle non enregistrée : ' + dire(e), true);
        });
      };
    });
  }

  SF.vue('reglages', params => (params.get('onglet') === 'regles' ? ongletRegles() : ongletEtapes(params)));
})();
