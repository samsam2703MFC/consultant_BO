/* Le Suivi franchisé (12/12/2026) — l'écran « Le dossier » d'un franchisé (#dossier?id=<for_sf_dossiers.id>[&valider=1]),
 * la maquette 02 : à gauche la frise datée, au centre l'étape en cours (cases, délai, « Valider l'étape » avec l'aperçu de
 * l'e-mail et du SMS, étape précédente, arrêter, rouvrir) et le fil des échanges, à droite l'application du franchisé
 * (PIN, QR, accès), le countdown et les formateurs du dossier.
 *
 * Lectures : GET /dossiers/{id} (la vue, le fil lu au CRM) ; puis GET /countdown/projets/{id} (PIN, lien, appareils, points)
 * et GET /formation/suivi (les blocs et formateurs du dossier, par son NOM). Gestes : PUT …/cases, PUT …/dates,
 * POST …/precedente|arreter|rouvrir|valider|premier-mail, POST …/fil, POST /countdown/projets/{id}/acces, POST /formation/envoyer.
 * Le premier e-mail du suivi (l'étape 0, `premierMail.aEnvoyer` de la vue) : une carte au-dessus de l'étape, l'aperçu de
 * « Valider l'étape » (mêmes canaux, texte modifiable), sans avancer l'étape.
 * Un geste rend la vue SANS les réponses du CRM (filPartiel) : les lignes « crm: » déjà affichées sont gardées.
 * &valider=1 : l'aperçu de « Valider l'étape » s'ouvre à l'arrivée (les captures) ; &premier=1 : celui du premier e-mail.
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;
  const $ = id => document.getElementById(id);

  let S = null;   // l'écran affiché : {id, v (la vue), fil, crmErreur, cd (le projet du countdown), cdErr, fo ({blocs, cand}), foErr,
                  // compose (email · sms · note), br (un brouillon du fil par canal), res (les résumés en saisie), filTout}

  /* --- petites règles ------------------------------------------------------------------------------------------- */
  /** Minuscules, sans accents. */
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[̀-ͯ]/g, '');
  /** L'étape « formation » (la règle sf_quoi_guides) : la PREMIÈRE dont le nom contient le mot « formation ». */
  const etapeFormation = etapes => etapes.findIndex(e => /(^|[^a-z0-9])formation($|[^a-z0-9])/.test(plat(e.nom)));
  /** La couleur d'une phase (#rgb ou #rrggbb des réglages), sinon le vert de la phase Formation. */
  const couleurPhase = c => /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(String(c || '').trim()) ? String(c).trim() : 'var(--green)';
  const heure = d => { const m = /\d{4}-\d{2}-\d{2}[ T](\d{2}):(\d{2})/.exec(String(d || '')); return m ? m[1] + ':' + m[2] : ''; };
  const quand = d => SF.fDc(d) + (heure(d) && heure(d) !== '12:00' ? ' ' + heure(d) : '');
  /** « Pierre B. · Recrutement & développement » → « Pierre B. ». */
  const qui = p => String(p || '').split(' · ')[0];
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  const LANGUES = { fr: 'française', nl: 'néerlandaise', en: 'anglaise' };
  // La langue que lit le franchisé (au CRM : la pastille NL / EN à côté du nom, « lit le néerlandais » sous un message libre).
  const LIT = { nl: 'Lit le néerlandais', en: 'Lit l’anglais' };
  const { e164, mobile, coutSms } = SF;
  const compteSms = t => { const c = coutSms(t); return `${c.n} / ${c.limite} caractères · ${pluriel(c.parts, 'SMS', 'SMS')}${c.unicode ? ' · accents hors GSM-7' : ''}`; };
  // Deux tracés au trait (SF.trait), dans la couleur du texte : l'alerte et l'enveloppe.
  const ICO_ALERTE = SF.trait('alerte');
  const ICO_MAIL = SF.trait('mail');
  const apiId = () => '/dossiers/' + S.id;
  const ouvert = () => S.v.dossier.statut === 'ouvert';
  /** Relance l'écran (relit tout). */
  const recharger = () => SF.aller(location.hash);

  /* --- l'en-tête ------------------------------------------------------------------------------------------------- */
  function entete() {
    const d = S.v.dossier;
    const cd = S.v.countdown;
    const ville = d.ville || '';
    const enseigne = cd && cd.nom ? cd.nom : (ville ? 'L’Atelier By ' + ville : '');
    const tel = String(d.telephone || '').replace(/[^\d+]/g, '');
    const crm = SF.CFG && SF.CFG.crmUrl && d.email ? String(SF.CFG.crmUrl).replace(/#.*$/, '') + '#candidat=' + encodeURIComponent(d.email) : '';
    const tags = [];
    if (LIT[d.lang]) tags.push(`<span class="chip chip--neutral sf-d-tag sf-d-lang" title="${esc(LIT[d.lang])}">${esc(String(d.lang).toUpperCase())}</span>`);
    if (d.signeLe) tags.push(`<span class="chip sf-d-tag sf-d-tag--ok">✓ Contrat signé le ${esc(SF.fDc(d.signeLe))}</span>`);
    if (d.statut === 'arrete') tags.push(`<span class="chip sf-d-tag sf-d-tag--ko" title="${esc(d.motif)}">Parcours arrêté</span>`);
    else if (d.statut === 'abouti') tags.push('<span class="chip sf-d-tag sf-d-tag--ok">Parcours abouti</span>');
    if (cd && cd.ouverture) tags.push(`<span class="chip chip--neutral sf-d-tag">Ouverture ${esc(SF.fJ(cd.ouverture))} · ${esc(SF.fDc(cd.ouverture))}</span>`);
    SF.entete('Dossiers en ouverture' + (ville ? ' › ' + ville : ''), d.nom,
      tags.join('')
      + (tel ? `<a class="btn" href="tel:${esc(tel)}">Appeler</a>` : '<button type="button" class="btn" disabled title="Aucun téléphone au dossier.">Appeler</button>')
      + '<button type="button" class="btn" data-a="ecrire">Écrire</button>'
      + (crm ? `<a class="btn" href="${esc(crm)}" target="_blank" rel="noopener">Fiche au CRM ↗</a>` : ''));
    $('titre').innerHTML = esc(d.nom) + (enseigne ? ` <span class="sf-d-enseigne">· ${esc(enseigne)}</span>` : '');
    document.title = d.nom + ' — Suivi franchisé';
  }

  /* --- la frise -------------------------------------------------------------------------------------------------- */
  function frise() {
    const v = S.v;
    const pris = new Set();
    // Le numéro d'une étape de la frise : la première étape de ce nom pas encore prise (les étapes y viennent dans l'ordre).
    const indice = titre => { const i = v.etapes.findIndex(e => e.nom === titre && !pris.has(e.i)); if (i >= 0) pris.add(i); return i; };
    let phase = null;
    const lignes = (v.frise || []).map(l => {
      if (l.type === 'ajd') return `<div class="sf-ajd">Aujourd’hui · ${esc(SF.fDc(l.date))}</div>`;
      let rond = '';
      let cls = '';
      let titre = esc(l.titre);
      let badge = '';
      let date = l.date ? SF.fDc(l.date) : '';
      let phaseC = '';
      if (l.type === 'etape') {
        const i = indice(l.titre);
        const e = v.etapes[i] || {};
        rond = i >= 0 ? String(i + 1) : '';
        cls = l.etat === 'ok' ? 'is-ok' : l.etat === 'cur' ? 'is-cur' : '';
        if (l.etat === 'cur' && !l.date) date = 'en cours';
        const c = couleurPhase(e.couleur);
        if (c !== phase) { phaseC = c; phase = c; }   // le filet de la phase : en tête de sa première étape
      } else if (l.type === 'ouverture') {
        rond = ''; cls = 'is-ouv'; titre = `<span class="sf-d-acc">${esc(l.titre)}</span>`;
      } else {
        rond = l.etat === 'ok' ? '✓' : '';
        cls = l.etat === 'ok' ? 'is-ok' : '';
        if (l.etat === 'retard') badge = '<span class="sf-st sf-st--ko">en retard</span>';
      }
      // Le badge (« en retard ») dans sa propre case de largeur fixe, à droite : aligné d'une ligne à l'autre.
      return `<div class="sf-fe${phaseC ? ' is-phase' : ''}"${phaseC ? ` style="--ph:${phaseC}"` : ''}><span class="sf-fe-d">${esc(date)}</span><span class="sf-fe-r ${cls}">${esc(rond)}</span>`
        + `<span class="sf-fe-x">${titre}${l.sous ? `<small>${esc(l.sous)}</small>` : ''}</span>${badge ? `<span class="sf-fe-b">${badge}</span>` : ''}</div>`;
    });
    return `<div class="sf-h3">Le dossier, date par date</div><div class="sf-frise">${lignes.join('') || '<div class="vide">Rien à dater.</div>'}</div>`;
  }

  /* --- l'étape en cours ------------------------------------------------------------------------------------------ */
  function blocsFormation() {
    const fo = S.fo;
    if (!fo) return S.foErr ? `<p class="error">${esc(S.foErr)}</p>` : '';
    const g = (S.v.guides && S.v.guides.formation) || { requis: 0, valides: 0, manque: [] };
    const manque = new Set((g.manque || []).map(Number));
    const parN = {};
    ((fo.cand && fo.cand.blocs) || []).forEach(b => { parN[b.n] = b; });
    const cases = (fo.blocs || []).map(b => {
      const c = parN[b.n] || {};
      const pre = b.phase === 'pre';
      const fait = pre ? !manque.has(b.n) : !!c.valideLe;
      // or : validé par le formateur, mais pas encore compté (une compétence bloquante d'avant l'ouverture à revoir) ;
      // un bloc pas encore touché reste neutre (la maquette).
      const aval = !fait && pre && !!c.valideLe;
      const etat = fait ? 'is-ok' : aval ? 'is-aval' : '';
      const titre = `Bloc ${b.n} · ${b.titre}` + (c.formateur ? ` · ${c.formateur}` : '')
        + (c.valideLe ? ` · validé le ${SF.fD(c.valideLe)}` + (aval ? ', compétence bloquante à revoir' : '') : pre ? ' · à valider avant l’ouverture' : '');
      return `<span class="sf-bloc ${etat}" title="${esc(titre)}">${b.n}</span>`;
    }).join('');
    return `<div class="sf-d-sec"><div class="sf-h3">Les blocs de formation <i>${esc(pluriel((fo.blocs || []).length, 'bloc', 'blocs'))}</i></div>`
      + `<div class="sf-blocs">${cases}</div>`
      + (g.requis ? `<div class="sf-petit sf-mut sf-d-sous-l">Blocs d’avant l’ouverture : ${g.valides}/${g.requis} validés</div>` : '') + '</div>';
  }

  function delai(c) {
    const dl = c.delai;
    if (!dl) return '';
    const unite = dl.unite === 'mois' ? 'mois' : (dl.n > 1 ? 'jours' : 'jour');
    const ref = dl.ref === -1 ? 'la signature du contrat' : `« ${(S.v.etapes[dl.ref] || {}).nom || 'l’étape précédente'} »`;
    const corriger = ouvert() ? `<button type="button" class="linklike" data-a="depart">✎ ${dl.depuis ? 'Corriger la date de départ' : 'Saisir la date de départ'}</button>` : '';
    if (!dl.depuis) {
      return `<div class="sf-d-sec"><div class="sf-h3">Délai minimum</div><div class="sf-petit">${dl.n} ${unite} depuis ${esc(ref)}</div>`
        + `<div class="sf-petit sf-d-stop">Date de départ inconnue : à saisir pour valider.</div>${corriger}</div>`;
    }
    const total = Math.max(1, SF.jours(dl.des) - SF.jours(dl.depuis));
    const ecoule = Math.min(total, Math.max(0, -SF.jours(dl.depuis)));
    const fini = SF.jours(dl.des) <= 0;
    return `<div class="sf-d-sec"><div class="sf-h3">Délai minimum</div>`
      + `<div class="sf-d-delai"><span class="sf-petit">${dl.n} ${unite} depuis ${esc(ref)}, le ${esc(SF.fD(dl.depuis))}</span>`
      + `<span class="sf-petit ${fini ? 'sf-d-ok' : 'sf-or'}">${fini ? '✓ écoulé' : 'dès le ' + esc(SF.fD(dl.des))}</span></div>`
      + `<div class="sf-jauge"><i class="${fini ? '' : 'is-or'}" style="width:${Math.round(100 * ecoule / total)}%"></i></div>${corriger}</div>`;
  }

  function lignesCases(c) {
    const actif = ouvert();
    return c.cases.map(x => {
      const absent = x.fait && x.valeur === 'absent';
      const manuelle = x.type === 'case' || x.type === 'remis' || x.type === 'rdv' || x.type === 'formulaire' || x.type === 'immersion' || x.type === 'franchises' || x.type === 'mail';
      const chk = x.fait
        ? `<span class="sf-chk is-on${absent ? ' is-ko' : ''}" aria-label="fait">${absent ? '✕' : '✓'}</span>`
        : actif && manuelle ? `<button type="button" class="sf-chk" data-a="cocher" data-k="${esc(x.k)}" aria-label="Cocher « ${esc(x.label)} »" title="Cocher"></button>`
          : '<span class="sf-chk"></span>';
      const detail = x.fait
        ? [SF.fDc(x.at), qui(x.par), x.type === 'presence' ? (absent ? 'annulé' : 'présent') : x.type === 'montant' ? x.valeur : ''].filter(Boolean).join(' · ') : '';
      let saisie = '';
      if (!x.fait && actif && x.type === 'presence') {
        saisie = `<div class="sf-cs-act"><button type="button" class="btn btn--sm" data-a="presence" data-k="${esc(x.k)}" data-p="present">Présent</button>`
          + `<button type="button" class="btn btn--sm" data-a="presence" data-k="${esc(x.k)}" data-p="absent">Annulé</button></div>`;
      } else if (!x.fait && actif && x.type === 'montant') {
        saisie = `<div class="sf-cs-act"><button type="button" class="btn btn--sm" data-a="montant" data-k="${esc(x.k)}">Saisir la date et le montant</button></div>`;
      } else if (!x.fait && actif && x.type === 'resume') {
        saisie = `<div class="sf-cs-act sf-cs-resume"><textarea rows="3" data-resume="${esc(x.k)}" placeholder="Le résumé">${esc(S.res[x.k] || '')}</textarea>`
          + `<button type="button" class="btn btn--sm" data-a="resume" data-k="${esc(x.k)}">Ranger au fil</button></div>`;
      }
      const retirer = x.fait && !x.auto && x.type !== 'resume' && actif
        ? `<button type="button" class="sf-cs-x" data-a="decocher" data-k="${esc(x.k)}" title="Décocher" aria-label="Décocher « ${esc(x.label)} »">✕</button>` : '<span class="sf-cs-x"></span>';
      return `<div class="sf-cs">${chk}<div class="sf-cs-l"><span>${esc(x.label)}</span>${detail ? ` <small class="sf-mut">· ${esc(detail)}</small>` : ''}`
        + (x.mot ? `<div class="sf-cs-mot">« ${esc(x.mot)} »</div>` : '') + saisie + '</div>'
        + `<span class="sf-cs-c sf-cs-c--req">${x.requis ? '<span class="sf-pil sf-pil--req">requis</span>' : ''}</span>`
        + `<span class="sf-cs-c sf-cs-c--auto">${x.type === 'mail' ? '<span class="sf-pil sf-pil--auto" title="Se coche d’elle-même quand l’e-mail de l’étape part.">auto</span>' : ''}</span>`
        + retirer + '</div>';
    }).join('');
  }

  function carteEtape() {
    const v = S.v;
    const d = v.dossier;
    const c = v.courante;
    const n = v.etapes.length;
    if (!c) return `<div class="sf-d-sec"><div class="sf-h3">Parcours</div><p class="sf-petit sf-d-stop">L’étape de ce dossier n’existe plus dans les réglages.</p></div>`;
    const etat = d.statut === 'arrete' ? 'arrêté' : d.statut === 'abouti' ? 'abouti' : 'en cours';
    const iF = etapeFormation(v.etapes);
    let html = `<div class="sf-d-sec sf-d-sec--tete"><div class="sf-h3">Parcours · étape ${c.i + 1} sur ${n} · ${etat}${c.qui ? `<i>qui : ${esc(c.qui)}</i>` : ''}</div>`
      + `<div class="sf-d-nom">${esc(c.nom)}</div>`
      + (d.statut === 'arrete' ? `<div class="sf-petit sf-d-stop">Arrêté${d.motif ? ' : ' + esc(d.motif) : ''}</div>` : '') + '</div>';
    if (c.i === iF) html += blocsFormation();
    html += delai(c);
    if (c.cases.length) html += `<div class="sf-d-sec"><div class="sf-h3">À cocher <i>${c.cases.filter(x => x.fait).length} / ${c.cases.length}</i></div>${lignesCases(c)}</div>`;
    if (d.statut !== 'ouvert') {
      html += '<div class="sf-d-sec sf-d-pied"><span class="sf-d-esp"></span><button type="button" class="btn btn--primary" data-a="rouvrir">Rouvrir le parcours</button></div>';
    } else {
      html += '<div class="sf-d-sec sf-d-pied">'
        + (c.blocage ? `<div class="sf-d-raison">${esc(c.blocage)}</div>` : '')
        + `<button type="button" class="btn" data-a="precedente"${c.i === 0 ? ' disabled title="Le dossier est à la première étape."' : ''}>↩ Étape précédente</button><span class="sf-d-esp"></span>`
        // Tant que la carte du premier e-mail est affichée, « Aperçu et envoi » est la seule action bordeaux.
        + `<button type="button" class="btn${v.premierMail && v.premierMail.aEnvoyer ? '' : ' btn--primary'}" data-a="valider"${c.blocage ? ` disabled title="${esc(c.blocage)}"` : ''}>Valider l’étape</button>`
        + '<button type="button" class="btn" data-a="arreter">Arrêter</button></div>';
    }
    return html;
  }

  /** Le premier e-mail du suivi, tant qu'il n'est pas parti ('' sinon : la carte est cachée). */
  function cartePremier() {
    const p = S.v.premierMail;
    if (!p || !p.aEnvoyer) return '';
    return `<div class="sf-d-sec sf-d-sec--tete sf-d-pied"><div class="sf-h3">Premier e-mail du suivi — « ${esc(p.etape)} »</div><span class="sf-d-esp"></span>`
      + '<button type="button" class="btn btn--primary" data-a="premier">Aperçu et envoi</button></div>';
  }

  /* --- le fil ---------------------------------------------------------------------------------------------------- */
  const SMS_STATUTS = { DELIVERED: '✓ reçu', SENT: 'chez l’opérateur', QUEUE: 'chez l’opérateur', ACCEPTED: 'chez l’opérateur', UNDELIVERED: 'non délivré', FAILED: 'non délivré', EXPIRED: 'expiré', REJECTED: 'non délivré' };
  function bulle(l) {
    const canal = l.canal === 'sms' ? 'SMS' : l.canal === 'note' || l.sens === 'note' ? 'Note' : 'E-mail';
    const echec = l.statut === 'echec';
    const meta = [canal, quand(l.le)];
    if (l.sens === 'sortant' && l.statut === 'envoye') meta.push(l.canal === 'sms' ? 'parti' : 'envoyé');
    if (l.statut === 'brouillon') meta.push('brouillon, pas parti');
    if (l.smsStatut) meta.push(SMS_STATUTS[String(l.smsStatut).toUpperCase()] || String(l.smsStatut).toLowerCase());
    if (l.par && l.sens !== 'entrant') meta.push(qui(l.par));
    const cls = l.sens === 'entrant' ? 'is-in' : l.sens === 'note' || l.canal === 'note' ? 'is-note' : 'is-out';
    const objet = l.canal === 'email' && l.objet ? `<div class="sf-bulle-o">${esc(l.objet)}</div>` : l.canal === 'note' && l.objet && l.objet !== 'Note' ? `<div class="sf-bulle-o">${esc(l.objet)}</div>` : '';
    return `<div class="sf-bulle ${cls}">${objet}<div class="sf-bulle-t">${esc(l.texte)}</div>`
      + (echec ? `<div class="sf-bulle-ko">${ICO_ALERTE}${l.canal === 'sms' ? 'SMS non parti' : 'E-mail non parti'}</div>` : '')
      + `<div class="sf-bulle-m">${esc(meta.join(' · '))}</div></div>`;
  }
  function composer() {
    const d = S.v.dossier;
    const num = e164(d.telephone);
    const raisonSms = !SF.smsPret() ? SF.SMS_NON : !num ? 'Aucun numéro au dossier.' : !mobile(num) ? 'Numéro fixe : un SMS n’y arrive pas.' : '';
    const raisonMail = d.email ? '' : 'Aucune adresse e-mail au dossier.';
    const b = (k, l, raison) => `<button type="button" class="btn btn--sm${S.compose === k ? ' is-on' : ''}" data-a="compose" data-k="${k}"${raison ? ` disabled title="${esc(raison)}"` : ''}>${l}</button>`;
    let form = '';
    // Un message libre part tel quel, jamais traduit : le dire pour un franchisé qui ne lit pas le français.
    const langue = LIT[d.lang] ? `<div class="tag-warn sf-d-alerte">${esc(LIT[d.lang])} : ce message part tel quel, sans traduction.</div>` : '';
    if (S.compose === 'email') {
      form = `<div class="sf-compose">${langue}<input type="text" id="sf-c-objet" placeholder="Objet" aria-label="Objet" maxlength="190" value="${esc(S.br.email.objet)}">`
        + `<textarea id="sf-c-texte" rows="6" placeholder="Votre message à ${esc(d.email)}" aria-label="Message">${esc(S.br.email.texte)}</textarea>`
        + '<div class="sf-compose-b"><button type="button" class="btn btn--sm" data-a="compose" data-k="">Annuler</button><button type="button" class="btn btn--sm" data-a="envoyer">Envoyer l’e-mail</button></div></div>';
    } else if (S.compose === 'sms') {
      form = `<div class="sf-compose">${langue}<textarea id="sf-c-texte" rows="4" placeholder="Votre SMS au ${esc(num)}" aria-label="SMS">${esc(S.br.sms.texte)}</textarea>`
        + `<div class="sf-compose-b"><span class="sf-petit sf-mut" id="sf-c-compte">${esc(compteSms(S.br.sms.texte))}</span><span class="sf-d-esp"></span>`
        + '<button type="button" class="btn btn--sm" data-a="compose" data-k="">Annuler</button><button type="button" class="btn btn--sm" data-a="envoyer">Envoyer le SMS</button></div></div>';
    } else if (S.compose === 'note') {
      form = `<div class="sf-compose"><textarea id="sf-c-texte" rows="3" placeholder="Une note pour l’équipe" aria-label="Note">${esc(S.br.note.texte)}</textarea>`
        + '<div class="sf-compose-b"><button type="button" class="btn btn--sm" data-a="compose" data-k="">Annuler</button><button type="button" class="btn btn--sm" data-a="envoyer">Ajouter la note</button></div></div>';
    }
    return `<div class="sf-compose-bar">${b('email', 'E-mail', raisonMail)}${b('sms', 'SMS', raisonSms)}${b('note', 'Note', '')}</div>${form}`;
  }
  const FIL_VU = 12;   // au-delà, les plus anciens sont repliés
  function carteFil() {
    const tous = (S.fil || []).slice().reverse();   // du plus ancien au plus récent
    const vus = S.filTout ? tous : tous.slice(-FIL_VU);
    const caches = tous.length - vus.length;
    return '<div class="sf-h3">Échanges avec le franchisé <i title="Depuis la signature. L’historique d’avant reste dans la fiche du CRM.">depuis la signature · avant : au CRM</i></div>'
      + (S.crmErreur ? `<div class="tag-warn sf-d-alerte">${esc(S.crmErreur)}</div>` : '')
      + (caches > 0 ? `<button type="button" class="linklike" data-a="filTout">Afficher les ${caches} échanges précédents</button>` : '')
      + (vus.length ? `<div class="sf-fil">${vus.map(bulle).join('')}</div>` : '<div class="vide">Aucun échange depuis la signature.</div>')
      + composer();
  }

  /* --- la colonne de droite : application, countdown, formateurs --------------------------------------------------- */
  function qr(url) {
    if (!url || typeof window.qrcode !== 'function') return '<span class="sf-qr"></span>';
    try {
      const q = window.qrcode(0, 'M'); q.addData(url); q.make();
      return `<span class="sf-qr" title="${esc(url)}">${q.createSvgTag({ cellSize: 3, margin: 0, scalable: true })}</span>`;
    } catch (e) { return '<span class="sf-qr"></span>'; }
  }
  function carteApp() {
    const cd = S.v.countdown;
    const h = '<div class="sf-h3">Application du franchisé</div>';
    if (!cd) return h + '<div class="vide">Pas encore d’application pour ce dossier.</div>';
    const p = S.cd;
    if (!p) return h + (S.cdErr ? `<p class="error">${esc(S.cdErr)}</p>` : '<div class="vide">Chargement…</div>');
    const pin = String(p.pin || '');
    const app = (p.acces || []);
    const vu = app.reduce((m, a) => (a.vu > m ? a.vu : m), '');
    const envoye = p.accesEnvoye ? `<span class="sf-mut">accès envoyé le ${esc(SF.fD(p.accesEnvoye))}</span>` : '<span class="sf-or">PIN pas encore envoyé</span>';
    return h + `<div class="sf-app">${qr(p.lienDirect)}<div class="sf-petit">`
      + `<div>PIN <span class="sf-pin">${pin ? esc(pin.replace(/^(\d{3})(\d{3})$/, '$1 $2')) : '—'}</span></div>`
      + `<div class="sf-mut">${app.length ? esc(pluriel(app.length, 'appareil', 'appareils') + (vu ? ' · vu le ' + SF.fDc(vu) : '')) : 'aucun appareil'}</div>`
      + `<div>${envoye}</div>`
      + `<div class="sf-app-l"><button type="button" class="linklike" data-a="copier"${p.lienDirect ? '' : ' disabled'}>Copier le lien</button>`
      + '<button type="button" class="linklike" data-a="acces">Renvoyer l’accès</button></div></div></div>'
      + `<a class="linklike sf-d-lien" href="${SF.lien('application', { id: +S.id })}">Régler l’application ›</a>`;
  }
  const RESP = { franchise: 'Franchisé', atelier: 'L’Atelier By', ensemble: 'Ensemble' };
  const respDe = p => (RESP[p.resp] || '') + (p.respNom && p.resp !== 'franchise' ? ' · ' + p.respNom : '');
  function carteCountdown() {
    const cd = S.v.countdown;
    const h = i => `<div class="sf-h3">Countdown${i ? `<i>${esc(i)}</i>` : ''}</div>`;
    if (!cd) return h('') + `<div class="vide">Pas encore de countdown.</div><a class="linklike sf-d-lien" href="${SF.lien('taches')}">Countdown et tâches ›</a>`;
    const p = S.cd;
    if (!p) return h('') + (S.cdErr ? `<p class="error">${esc(S.cdErr)}</p>` : '<div class="vide">Chargement…</div>');
    const pts = (p.points || []).filter(x => x.statut !== 'done' && x.statut !== 'na' && x.type !== 'J').map(x => {
      const dates = Array.isArray(x.rec) && x.rec.length ? x.rec : x.date ? [x.date] : [];
      const proch = dates.filter(dd => SF.jours(dd) >= 0).sort()[0] || dates.slice().sort().pop() || '';
      return Object.assign({}, x, { quand: proch });
    }).filter(x => x.quand).sort((a, b) => (a.quand < b.quand ? -1 : a.quand > b.quand ? 1 : 0));
    const retard = pts.filter(x => SF.jours(x.quand) < 0).length;
    const semaine = pts.filter(x => { const j = SF.jours(x.quand); return j >= 0 && j < 7; }).length;
    const ouv = p.projet && p.projet.ouverture;
    const lignes = pts.slice(0, 5).map(x => {
      const enRetard = SF.jours(x.quand) < 0;
      const jn = ouv ? SF.jours(ouv) - SF.jours(x.quand) : null;
      return `<div class="sf-tr"><span class="sf-tr-d${enRetard ? ' is-ko' : ''}">${esc(SF.fDc(x.quand))}${jn !== null ? ' · ' + (jn >= 0 ? 'J-' + jn : 'J+' + -jn) : ''}</span>`
        + `<span class="sf-tr-x">${esc(x.titre)}<small>${esc([respDe(x), enRetard ? 'en retard' : ''].filter(Boolean).join(' · '))}</small></span></div>`;
    }).join('');
    return h([retard ? retard + ' en retard' : '', semaine ? semaine + ' cette semaine' : ''].filter(Boolean).join(' · '))
      + (lignes || '<div class="vide">Aucun point à venir.</div>')
      + `<a class="linklike sf-d-lien" href="${SF.lien('taches', { id: +cd.id })}">Ouvrir le countdown ›</a>`;
  }
  function carteFormateurs() {
    const h = '<div class="sf-h3">Formateurs de ce dossier</div>';
    if (!S.fo) return h + (S.foErr ? `<p class="error">${esc(S.foErr)}</p>` : '<div class="vide">Chargement…</div>');
    const blocs = (S.fo.cand && S.fo.cand.blocs) || [];
    // L'écran Formateurs vit sur la page Formation des candidats (SF.lien : ../formation-candidats/#formateurs).
    const tous = `<a class="linklike sf-d-lien" href="${SF.lien('formateurs')}">Formateurs ›</a>`;
    if (!blocs.length) return h + '<div class="vide">Pas de formation suivie pour ce dossier.</div>' + tous;
    // Les blocs qui se suivent avec le même formateur : une ligne (« Blocs 1-6 »).
    const groupes = [];
    blocs.forEach(b => {
      const g = groupes[groupes.length - 1];
      if (g && g.nom === b.formateur && g.fin === b.n - 1) { g.fin = b.n; } else { groupes.push({ nom: b.formateur, email: b.email, envoyeLe: b.envoyeLe, debut: b.n, fin: b.n }); }
    });
    return h + groupes.map(g => {
      const lib = g.debut === g.fin ? 'Bloc ' + g.debut : `Blocs ${g.debut}-${g.fin}`;
      const sous = !g.nom ? '' : g.envoyeLe ? 'lien envoyé le ' + SF.fDc(g.envoyeLe) : g.email ? 'lien pas encore envoyé' : 'sans e-mail';
      const bouton = !g.nom ? '<span class="sf-tr-b"></span>'
        : `<button type="button" class="btn btn--icon sf-tr-b" data-a="formateur" data-nom="${esc(g.nom)}"${g.email ? ` title="Envoyer son lien à ${esc(g.email)}"` : ' disabled title="Aucune adresse e-mail pour ce formateur."'} aria-label="Envoyer son lien à ${esc(g.nom)}">${ICO_MAIL}</button>`;
      return `<div class="sf-tr"><span class="sf-tr-d">${esc(lib)}</span><span class="sf-tr-x">${g.nom ? esc(g.nom) : '<span class="sf-or">à désigner</span>'}${sous ? `<small>${esc(sous)}</small>` : ''}</span>${bouton}</div>`;
    }).join('') + tous;
  }

  /* --- le rendu -------------------------------------------------------------------------------------------------- */
  const CARTES = { frise, premier: cartePremier, etape: carteEtape, fil: carteFil, app: carteApp, cd: carteCountdown, form: carteFormateurs };
  // La carte du premier e-mail suit l'étape (elle se cache une fois l'e-mail parti).
  function maj(...noms) {
    if (noms.includes('etape') && !noms.includes('premier')) noms.push('premier');
    noms.forEach(n => { const el = $('sf-d-' + n); if (el) { el.innerHTML = CARTES[n](); el.hidden = el.innerHTML === ''; } });
  }
  function rendre() {
    entete();
    const carte = (n, cls) => { const h = CARTES[n](); return `<section class="card sf-d-carte${cls ? ' ' + cls : ''}" id="sf-d-${n}"${h ? '' : ' hidden'}>${h}</section>`; };
    $('page').innerHTML = `<div class="sf-d"><div class="sf-d-grille">${carte('frise', 'sf-d-pad')}`
      + `<div class="sf-d-col">${carte('premier')}${carte('etape', 'sf-d-etape')}${carte('fil', 'sf-d-pad')}</div>`
      + `<div class="sf-d-col">${carte('app', 'sf-d-pad')}${carte('cd', 'sf-d-pad')}${carte('form', 'sf-d-pad')}</div></div></div>`;
  }
  /** La vue rendue par un geste : le fil du cockpit, plus les réponses du CRM déjà lues (filPartiel). */
  function appliquer(r) {
    const crm = r.filPartiel ? (S.fil || []).filter(l => String(l.id).startsWith('crm:')) : [];
    S.v = r;
    S.fil = (r.fil || []).concat(crm).sort((a, b) => (a.le < b.le ? 1 : a.le > b.le ? -1 : 0));
    if (!r.filPartiel) S.crmErreur = r.crmErreur || null;
  }
  function appliquerFil(r) {
    const crm = r.filPartiel ? (S.fil || []).filter(l => String(l.id).startsWith('crm:')) : [];
    S.fil = (r.fil || []).concat(crm).sort((a, b) => (a.le < b.le ? 1 : a.le > b.le ? -1 : 0));
    if (!r.filPartiel) S.crmErreur = r.crmErreur || null;
  }
  /** Un refus d'un geste : le dossier a changé ⇒ relu ; sinon le message. */
  // Les codes de refus du serveur, dits en clair (le noyau : SF.REFUS, SF.dire).
  const REFUS = SF.REFUS;
  const dire = e => SF.dire(e);
  function refus(e) {
    if (e.status === 409 && ['etape', 'arrete', 'abouti', 'ouvert', 'premier_deja'].includes(e.code)) {
      SF.toast(e.code === 'etape' ? 'Le dossier a changé entre-temps : il est relu.' : REFUS[e.code] + ' Le dossier est relu.', true); recharger(); return;
    }
    if (e.status === 422 && e.code === 'bloque') { SF.toast(e.data && e.data.raison ? e.data.raison : REFUS.bloque, true); recharger(); return; }
    SF.toast(dire(e), true);
  }
  /** Un geste sur l'étape (rend la vue) ; le bouton attend. */
  function geste(b, methode, chemin, corps, ok) {
    if (b) { b.disabled = true; b.classList.add('is-busy'); }
    const g = SF.gen();
    return SF.api(methode, apiId() + chemin, corps).then(r => {
      if (!SF.encore(g)) return r;
      appliquer(r);
      entete();
      maj('frise', 'etape', 'fil');
      if (ok) ok(r);
      return r;
    }, e => { if (b && b.isConnected) { b.disabled = false; b.classList.remove('is-busy'); } refus(e); throw e; });
  }

  /* --- les gestes ------------------------------------------------------------------------------------------------ */
  const aujIso = () => { const n = new Date(); return n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0'); };
  const champ = (id, l, html) => `<label class="sf-d-champ" for="${id}"><span>${esc(l)}</span>${html}</label>`;

  function caseDe(k) { return S.v.courante.cases.find(x => x.k === k); }
  function cocher(b) { const c = S.v.courante; geste(b, 'PUT', '/cases', { etape: c.i, k: b.dataset.k, fait: true }).catch(() => {}); }
  function decocher(b) {
    const x = caseDe(b.dataset.k);
    SF.confirmer(`Décocher « ${x ? x.label : b.dataset.k} » ?`, { ok: 'Décocher' }).then(oui => {
      if (oui) geste(b, 'PUT', '/cases', { etape: S.v.courante.i, k: b.dataset.k, fait: false }).catch(() => {});
    });
  }
  function presence(b) { geste(b, 'PUT', '/cases', { etape: S.v.courante.i, k: b.dataset.k, fait: true, valeur: b.dataset.p }).catch(() => {}); }
  function resume(b) {
    const zone = document.querySelector(`textarea[data-resume="${CSS.escape(b.dataset.k)}"]`);
    const mot = zone ? zone.value.trim() : '';
    if (!mot) { SF.toast('Le résumé est vide.', true); if (zone) zone.focus(); return; }
    geste(b, 'PUT', '/cases', { etape: S.v.courante.i, k: b.dataset.k, fait: true, mot }, () => { delete S.res[b.dataset.k]; }).catch(() => {});
  }
  function montant(b) {
    const x = caseDe(b.dataset.k);
    SF.modale({
      titre: x ? x.label : 'Montant',
      corps: champ('sf-m-date', 'Date du versement', `<input type="date" id="sf-m-date" value="${aujIso()}" max="${aujIso()}">`)
        + champ('sf-m-val', 'Montant', '<input type="text" id="sf-m-val" placeholder="15 000 €" maxlength="200">'),
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Cocher', primaire: true, a: f => {
        const at = f.el.querySelector('#sf-m-date').value;
        if (!at) { SF.toast('La date du versement manque.', true); return; }
        return geste(null, 'PUT', '/cases', { etape: S.v.courante.i, k: b.dataset.k, fait: true, at, valeur: f.el.querySelector('#sf-m-val').value.trim() }).then(() => f.fermer(), () => {});
      } }],
    });
  }
  function depart() {
    const dl = S.v.courante.delai;
    const ref = dl.ref === -1 ? 'la signature du contrat' : `« ${(S.v.etapes[dl.ref] || {}).nom || ''} »`;
    SF.modale({
      titre: 'Date de départ du délai',
      corps: champ('sf-dp', `Validation de ${ref}`, `<input type="date" id="sf-dp" value="${esc(dl.depuis || '')}" max="${aujIso()}">`),
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Enregistrer', primaire: true, a: f => {
        const date = f.el.querySelector('#sf-dp').value;
        if (!date) { SF.toast('Choisissez une date.', true); return; }
        return geste(null, 'PUT', '/dates', { etape: dl.ref, date }, () => SF.toast('Date de départ enregistrée.')).then(() => f.fermer(), () => {});
      } }],
    });
  }
  function precedente() {
    const c = S.v.courante;
    const opts = S.v.etapes.slice(0, c.i).map(e => `<option value="${e.i}"${e.i === c.i - 1 ? ' selected' : ''}>${e.i + 1}. ${esc(e.nom)}</option>`).join('');
    const quoi = vers => S.v.etapes.slice(vers, c.i).map(e => `« ${e.nom} »`).join(', ');   // leurs dates de validation partent
    const f = SF.modale({
      titre: 'Revenir à une étape précédente',
      corps: champ('sf-pr', 'Ramener le dossier à l’étape', `<select id="sf-pr">${opts}</select>`)
        + `<p class="sf-question sf-pr-q" id="sf-pr-q"></p>`,
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Ramener le dossier', primaire: true, a: g => {
        const vers = +g.el.querySelector('#sf-pr').value;
        return geste(null, 'POST', '/precedente', { vers }, () => SF.toast(`Dossier ramené à l’étape ${vers + 1}. Rien n’a été envoyé.`)).then(() => g.fermer(), () => {});
      } }],
    });
    const sel = f.el.querySelector('#sf-pr');
    const dire = () => { f.el.querySelector('#sf-pr-q').textContent = `Redeviennent à faire : ${quoi(+sel.value)}. Les cases cochées restent ; rien n’est envoyé au franchisé.`; };
    sel.addEventListener('change', dire);
    dire();
  }
  const MOTIFS = ['Projet abandonné par le candidat', 'Financement refusé', 'Emplacement perdu', 'Désaccord sur le contrat', 'Raison familiale'];
  function arreter() {
    SF.modale({
      titre: 'Arrêter le parcours',
      corps: champ('sf-ar-m', 'Motif', `<input type="text" id="sf-ar-m" list="sf-ar-l" maxlength="255"><datalist id="sf-ar-l">${MOTIFS.map(m => `<option value="${esc(m)}"></option>`).join('')}</datalist>`)
        + champ('sf-ar-n', 'Note (facultatif)', '<textarea id="sf-ar-n" rows="3"></textarea>')
        + '<p class="sf-question sf-mut">Rien n’est envoyé au franchisé ; la fiche du CRM est arrêtée aussi.</p>',
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Arrêter le parcours', danger: true, a: f => {
        const motif = f.el.querySelector('#sf-ar-m').value.trim();
        if (!motif) { SF.toast('Le motif manque.', true); f.el.querySelector('#sf-ar-m').focus(); return; }
        return geste(null, 'POST', '/arreter', { motif, note: f.el.querySelector('#sf-ar-n').value.trim() },
          r => SF.toast(r.crm ? 'Parcours arrêté.' : 'Parcours arrêté ici ; le CRM n’a pas suivi : arrêtez aussi la fiche au CRM.', !r.crm)).then(() => f.fermer(), () => {});
      } }],
    });
  }
  function rouvrir(b) {
    SF.confirmer('Rouvrir le parcours de ce dossier ? Il reprend à son étape ; rien n’est envoyé au franchisé.', { ok: 'Rouvrir' }).then(oui => {
      if (oui) geste(b, 'POST', '/rouvrir', {}, r => SF.toast(r.crm ? 'Parcours rouvert.' : 'Parcours rouvert ici ; le CRM n’a pas suivi : rouvrez aussi la fiche au CRM.', !r.crm)).catch(() => {});
    });
  }

  /* --- « Valider l'étape » : l'aperçu de ce qui part, puis la validation --------------------------------------------- */
  function valider(b) {
    const c = S.v.courante;
    if (b) { b.disabled = true; b.classList.add('is-busy'); }
    const g = SF.gen();
    const rendre2 = () => { if (b && b.isConnected) { b.disabled = !!(S.v.courante && S.v.courante.blocage); b.classList.remove('is-busy'); } };
    return SF.api('POST', apiId() + '/valider', { etape: c.i, apercu: true }).then(r => {
      rendre2();
      if (SF.encore(g)) apercu(c, r);
    }, e => {
      rendre2();
      if (!SF.encore(g)) return;
      if (e.status === 422 && e.code === 'bloque') {
        SF.modale({ titre: `Valider « ${c.nom} »`, corps: `<div class="sf-ap"><p class="sf-d-raison">${esc(e.data && e.data.raison ? e.data.raison : e.message)}</p></div>` });
        return;
      }
      refus(e);
    });
  }
  /** Le premier e-mail du suivi : l'aperçu (la composition de l'étape 0), puis l'envoi par la même fenêtre. */
  function premier(b) {
    const p = S.v.premierMail;
    if (b) { b.disabled = true; b.classList.add('is-busy'); }
    const g = SF.gen();
    const rendre2 = () => { if (b && b.isConnected) { b.disabled = false; b.classList.remove('is-busy'); } };
    return SF.api('POST', apiId() + '/premier-mail', { apercu: true }).then(r => {
      rendre2();
      if (SF.encore(g)) apercu({ i: 0, nom: p.etape }, { suivante: { i: 0, nom: p.etape }, envoi: r }, true);
    }, e => { rendre2(); if (SF.encore(g)) refus(e); });
  }
  /**
   * La fenêtre d'aperçu : « Valider l'étape » (ce que reçoit le dossier en arrivant à l'étape suivante), ou, `premierMail`
   * vrai, le premier e-mail du suivi (l'étape 0, rien n'est validé).
   */
  function apercu(c, r, premierMail) {
    const d = S.v.dossier;
    const m = r.envoi && r.envoi.mail;
    const s = r.envoi && r.envoi.sms;
    const suiv = r.suivante;
    const E = { mailMod: false, smsMod: false };   // « ✎ Modifier » ouvert (pas encore une retouche : il faut changer le texte)
    const langue = l => LANGUES[l] || l;
    const blocMail = () => {
      if (!suiv) return '';
      if (!m) return `<section class="sf-ap-bloc"><div class="sf-ap-tete"><span>E-mail</span></div><p class="sf-petit sf-mut">${d.email ? `Pas d’e-mail réglé pour l’étape « ${esc(suiv.nom)} ».` : 'Aucune adresse e-mail au dossier.'}</p></section>`;
      const alertes = [];
      if (!m.traduit) alertes.push(`${ICO_ALERTE}Pas de version ${esc(langue(m.lang))} : l’e-mail ne partira pas tel quel (modifiez-le pour l’envoyer).`);
      if (m.manques && m.manques.length) alertes.push(`${ICO_ALERTE}Variables vides : ${esc(m.manques.map(x => '{' + x + '}').join(', '))} — l’e-mail ne partira pas tel quel.`);
      const pieces = (m.pieces || []).map(p => esc(p.nom) + (p.repli ? ' (version française)' : '')).join(', ');
      return `<section class="sf-ap-bloc"><div class="sf-ap-tete"><label class="sf-ap-chk"><input type="checkbox" id="ap-mail"> Envoyer l’e-mail</label>`
        + `<span class="sf-petit sf-mut">à ${esc(m.a)}</span><span class="sf-d-esp"></span><button type="button" class="linklike" id="ap-mail-mod">✎ Modifier</button></div>`
        + (alertes.length ? `<div class="sf-ap-al" id="ap-mail-al">${alertes.map(a => `<div>${a}</div>`).join('')}</div>` : '')
        + '<div class="sf-ap-al" id="ap-mail-trous" hidden></div>'
        + `<div id="ap-mail-vue"><div class="sf-ap-objet"><span class="sf-mut">Objet :</span> ${esc(m.objet)}</div>`
        + `<iframe class="sf-ap-rendu" sandbox="" title="Rendu de l’e-mail" srcdoc="${esc(m.html || '')}"></iframe></div>`
        + `<div id="ap-mail-ed" hidden>${champ('ap-objet', 'Objet', `<input type="text" id="ap-objet" value="${esc(m.objet)}" maxlength="190">`)}`
        + `${champ('ap-texte', 'Texte', `<textarea id="ap-texte" rows="10">${esc(m.texte)}</textarea>`)}</div>`
        + (pieces ? `<div class="sf-petit sf-mut sf-ap-pj">Pièces jointes : ${pieces}</div>` : '') + '</section>';
    };
    const blocSms = () => {
      if (!suiv) return '';
      if (!s) return `<section class="sf-ap-bloc"><div class="sf-ap-tete"><span>SMS</span></div><p class="sf-petit sf-mut">${d.telephone ? `Pas de SMS réglé pour l’étape « ${esc(suiv.nom)} ».` : 'Sans numéro : aucun SMS.'}</p></section>`;
      const alertes = [];
      if (!SF.smsPret()) alertes.push(`${ICO_ALERTE}${esc(SF.SMS_NON)} Le SMS ne partira pas.`);
      else if (!s.mobile) alertes.push(`${ICO_ALERTE}Numéro fixe : le SMS ne partira pas.`);
      if (!s.traduit) alertes.push(`${ICO_ALERTE}Pas de version ${esc(langue(s.lang))} : le SMS ne partira pas tel quel (modifiez-le pour l’envoyer).`);
      if (s.manques && s.manques.length) alertes.push(`${ICO_ALERTE}Variables vides : ${esc(s.manques.map(x => '{' + x + '}').join(', '))} — le SMS ne partira pas tel quel.`);
      return `<section class="sf-ap-bloc"><div class="sf-ap-tete"><label class="sf-ap-chk"><input type="checkbox" id="ap-sms"> Envoyer le SMS</label>`
        + `<span class="sf-petit sf-mut">au ${esc(s.a)}</span><span class="sf-d-esp"></span>${s.mobile ? '<button type="button" class="linklike" id="ap-sms-mod">✎ Modifier</button>' : ''}</div>`
        + (alertes.length ? `<div class="sf-ap-al">${alertes.map(a => `<div>${a}</div>`).join('')}</div>` : '')
        + '<div class="sf-ap-al" id="ap-sms-trous" hidden></div>'
        + `<div class="sf-bulle is-out sf-ap-sms" id="ap-sms-vue"><div class="sf-bulle-t">${esc(s.texte)}</div></div>`
        + `<div id="ap-sms-ed" hidden><textarea id="ap-smstexte" rows="4" aria-label="Texte du SMS">${esc(s.texte)}</textarea></div>`
        + `<div class="sf-petit sf-mut" id="ap-sms-compte">${esc(compteSms(s.texte))}</div></section>`;
    };
    const corps = premierMail ? `<div class="sf-ap">${blocMail()}${blocSms()}</div>` : suiv
      ? `<div class="sf-ap"><p class="sf-petit sf-mut sf-ap-suite">Le dossier passe à l’étape ${suiv.i + 1} · « ${esc(suiv.nom)} ».</p>${blocMail()}${blocSms()}</div>`
      : '<div class="sf-ap"><p class="sf-question">Dernière étape : le parcours sera clôturé (abouti). Rien n’est envoyé.</p></div>';
    // Une retouche = le texte diffère VRAIMENT du composé (la règle du serveur) : « ✎ Modifier » sans rien changer ne
    // fait pas partir un e-mail non traduit ou à trous. Un texte retouché part tel quel (Ruling 6).
    const val = (f, sel) => { const el = f.el.querySelector(sel); return el ? el.value.trim() : ''; };
    const mailRetouche = f => E.mailMod && !!val(f, '#ap-objet') && !!val(f, '#ap-texte')
      && (val(f, '#ap-objet') !== String(m.objet).trim() || val(f, '#ap-texte') !== String(m.texte).trim());
    const smsRetouche = f => E.smsMod && !!val(f, '#ap-smstexte') && val(f, '#ap-smstexte') !== String(s.texte).trim();
    // Avec « ✎ Modifier » ouvert, ce sont les champs qui partent : vides, rien ne part.
    const peutMail = f => !!m && (E.mailMod ? !!val(f, '#ap-objet') && !!val(f, '#ap-texte') : true)
      && ((m.traduit && !(m.manques || []).length) || mailRetouche(f));
    const peutSms = f => !!s && SF.smsPret() && s.mobile && (E.smsMod ? !!val(f, '#ap-smstexte') : true) && ((s.traduit && !(s.manques || []).length) || smsRetouche(f));
    const envoyerMail = f => !!f.el.querySelector('#ap-mail') && f.el.querySelector('#ap-mail').checked;
    const envoyerSms = f => !!f.el.querySelector('#ap-sms') && f.el.querySelector('#ap-sms').checked;
    const partir = (f, avec) => {
      const corps2 = { etape: c.i, mail: avec && envoyerMail(f) && peutMail(f), sms: avec && envoyerSms(f) && peutSms(f) };
      if (corps2.mail && mailRetouche(f)) { corps2.objet = val(f, '#ap-objet'); corps2.texte = val(f, '#ap-texte'); }
      if (corps2.sms && smsRetouche(f)) corps2.smsTexte = val(f, '#ap-smstexte');
      if (avec && !corps2.mail && !corps2.sms) { SF.toast(premierMail ? 'Rien ne peut partir.' : 'Rien ne peut partir : utilisez « Valider sans envoi ».', true); return; }
      // Le premier e-mail : la route a ses propres noms (email, corps) et ne porte pas d'étape.
      const chemin = premierMail ? '/premier-mail' : '/valider';
      const envoye = premierMail ? { email: corps2.mail, sms: corps2.sms, objet: corps2.objet, corps: corps2.texte, smsTexte: corps2.smsTexte } : corps2;
      // Pendant l'envoi, aucun autre bouton de la fenêtre (ni « Annuler », ni l'autre validation).
      f.el.querySelectorAll('.modal__actions .btn').forEach(x => { x.disabled = true; });
      const gen = SF.gen();
      return SF.api('POST', apiId() + chemin, envoye).then(res => {
        f.fermer();
        if (!SF.encore(gen)) return;
        appliquer(res);
        entete();
        maj('frise', 'etape', 'fil');
        bilan(res, corps2, premierMail);
      }, e => { f.fermer(); refus(e); });
    };
    const actions = premierMail ? [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Envoyer', primaire: true, a: f => partir(f, true) }] : suiv
      ? [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Valider sans envoi', a: f => partir(f, false) }, { txt: 'Valider et envoyer', primaire: true, a: f => partir(f, true) }]
      : [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Valider l’étape', primaire: true, a: f => partir(f, false) }];
    const f = SF.modale({ titre: premierMail ? `Premier e-mail du suivi — « ${c.nom} »` : `Valider « ${c.nom} »`, corps, large: true, actions });
    // Les cases : cochées quand l'envoi est possible, grisées sinon (la raison en title).
    const caseMail = f.el.querySelector('#ap-mail');
    const caseSms = f.el.querySelector('#ap-sms');
    // Un « {…} » resté dans un texte retouché : dit, sans empêcher l'envoi.
    const trous = t => [...new Set((String(t).match(/\{[a-z_]+\}/g) || []))];
    const signaler = (sel, liste, quoi) => {
      const el = f.el.querySelector(sel);
      if (!el) return;
      el.hidden = !liste.length;
      el.innerHTML = liste.length ? `<div>${ICO_ALERTE}Variables restées entre accolades : ${esc(liste.join(', '))} — ${quoi} part tel quel.</div>` : '';
    };
    // Une case devient cochée quand l'envoi devient possible, décochée quand il ne l'est plus.
    const regler = (box, peut, raison) => {
      if (!box) return;
      const avant = !box.disabled;
      box.disabled = !peut;
      if (!peut) box.checked = false; else if (!avant) box.checked = true;
      box.closest('label').title = peut ? '' : raison;
    };
    const etat = () => {
      regler(caseMail, m && peutMail(f), 'L’e-mail ne peut pas partir tel quel : modifiez-le.');
      regler(caseSms, s && peutSms(f), !SF.smsPret() ? SF.SMS_NON : s && !s.mobile ? 'Numéro fixe.' : 'Le SMS ne peut pas partir tel quel : modifiez-le.');
      if (m) signaler('#ap-mail-trous', mailRetouche(f) ? trous(val(f, '#ap-objet') + ' ' + val(f, '#ap-texte')) : [], 'l’e-mail');
      if (s) signaler('#ap-sms-trous', smsRetouche(f) ? trous(val(f, '#ap-smstexte')) : [], 'le SMS');
      const prim = f.el.querySelector('.modal__actions .btn--primary');
      if (prim && suiv) prim.disabled = !(caseMail && caseMail.checked) && !(caseSms && caseSms.checked);
    };
    if (caseMail) { caseMail.disabled = true; caseMail.checked = false; }
    if (caseSms) { caseSms.disabled = true; caseSms.checked = false; }
    [caseMail, caseSms].forEach(x => x && x.addEventListener('change', etat));
    ['#ap-objet', '#ap-texte', '#ap-smstexte'].forEach(sel => { const el = f.el.querySelector(sel); if (el) el.addEventListener('input', etat); });
    const modMail = f.el.querySelector('#ap-mail-mod');
    if (modMail) modMail.addEventListener('click', () => {
      E.mailMod = true;
      f.el.querySelector('#ap-mail-vue').hidden = true;
      f.el.querySelector('#ap-mail-ed').hidden = false;
      modMail.hidden = true;
      etat();
      f.el.querySelector('#ap-texte').focus();
    });
    const modSms = f.el.querySelector('#ap-sms-mod');
    if (modSms) modSms.addEventListener('click', () => {
      E.smsMod = true;
      f.el.querySelector('#ap-sms-vue').hidden = true;
      f.el.querySelector('#ap-sms-ed').hidden = false;
      modSms.hidden = true;
      etat();
      f.el.querySelector('#ap-smstexte').focus();
    });
    const zoneSms = f.el.querySelector('#ap-smstexte');
    if (zoneSms) zoneSms.addEventListener('input', () => { f.el.querySelector('#ap-sms-compte').textContent = compteSms(zoneSms.value); });
    etat();
  }
  const DIT = {
    mail: { envoye: 'e-mail parti', echec: 'e-mail non parti (échec, dit au fil)', non_traduit: 'e-mail non parti : pas de version dans sa langue', manques: 'e-mail non parti : variables vides' },
    sms: { envoye: 'SMS parti', echec: 'SMS non parti (échec, dit au fil)', non_traduit: 'SMS non parti : pas de version dans sa langue', manques: 'SMS non parti : variables vides', fixe: 'SMS non parti : numéro fixe' },
  };
  function bilan(r, demande, premierMail) {
    const e = r.envois || {};
    const parts = [];
    if (demande.mail && DIT.mail[e.mail]) parts.push(DIT.mail[e.mail]);
    if (demande.sms && DIT.sms[e.sms]) parts.push(DIT.sms[e.sms]);
    if (r.crm === false) parts.push('le CRM n’a pas suivi la clôture');
    const ko = (demande.mail && e.mail !== 'envoye') || (demande.sms && e.sms !== 'envoye') || r.crm === false;
    const quoi = premierMail ? 'Premier e-mail du suivi' : r.dossier && r.dossier.statut === 'abouti' ? 'Parcours abouti' : 'Étape validée';
    SF.toast(quoi + (parts.length ? ' — ' + parts.join(' · ') : '') + '.', ko);
  }

  /* --- le fil : écrire ------------------------------------------------------------------------------------------- */
  function compose(b) {
    if (!b.dataset.k && S.compose) S.br[S.compose] = { objet: '', texte: '' };   // « Annuler » : le brouillon de ce canal part
    S.compose = b.dataset.k || null;
    maj('fil');
    const t = $('sf-c-objet') || $('sf-c-texte');
    if (t) t.focus();
  }
  function ecrire() {
    const d = S.v.dossier;
    S.compose = d.email ? 'email' : SF.smsPret() && mobile(e164(d.telephone)) ? 'sms' : 'note';
    compose({ dataset: { k: S.compose } });
    const el = $('sf-d-fil');
    if (el) el.scrollIntoView({ block: 'nearest' });
  }
  function envoyer(b) {
    const texte = ($('sf-c-texte') || {}).value || '';
    if (!texte.trim()) { SF.toast('Le message est vide.', true); return; }
    const corps = { canal: S.compose, texte: texte.trim() };
    if (S.compose === 'email') corps.objet = ($('sf-c-objet') || {}).value || '';
    b.disabled = true; b.classList.add('is-busy');   // pas de garde double-clic au serveur
    const g = SF.gen();
    SF.api('POST', apiId() + '/fil', corps).then(r => {
      if (!SF.encore(g)) return;
      appliquerFil(r);
      S.compose = null;
      S.br[corps.canal] = { objet: '', texte: '' };
      maj('fil');
      SF.toast(r.envoi === 'echec' ? (corps.canal === 'sms' ? 'SMS non parti : la raison est au fil.' : 'E-mail non parti : la raison est au fil.')
        : corps.canal === 'note' ? 'Note ajoutée.' : corps.canal === 'sms' ? 'SMS parti.' : 'E-mail parti.', r.envoi === 'echec');
    }, e => { if (b.isConnected) { b.disabled = false; b.classList.remove('is-busy'); } SF.toast(dire(e), true); });
  }

  /* --- l'application, les formateurs ------------------------------------------------------------------------------- */
  function copier() {
    const url = S.cd && S.cd.lienDirect;
    if (url) SF.copier(url, 'Lien copié.');
  }
  function acces() {
    const p = S.cd;
    const en = p.envoi || {};
    const num = e164(en.tel);
    const smsOk = SF.smsPret() && !!num && mobile(num);
    const f = SF.modale({
      titre: 'Renvoyer l’accès de l’application',
      large: true,
      corps: '<div class="sf-ap">'
        + `<section class="sf-ap-bloc"><div class="sf-ap-tete"><label class="sf-ap-chk"${en.email ? '' : ' title="Aucune adresse e-mail au dossier."'}><input type="checkbox" id="ac-mail"${en.email ? ' checked' : ' disabled'}> E-mail</label><span class="sf-petit sf-mut">${en.email ? 'à ' + esc(en.email) : 'aucune adresse'}</span></div>`
        + (en.objet ? `<div class="sf-ap-objet"><span class="sf-mut">Objet :</span> ${esc(en.objet)}</div><div class="sf-ap-texte">${esc(en.corps || '')}</div>` : '') + '</section>'
        + `<section class="sf-ap-bloc"><div class="sf-ap-tete"><label class="sf-ap-chk"${smsOk ? '' : ` title="${esc(!SF.smsPret() ? SF.SMS_NON : num ? 'Numéro fixe.' : 'Aucun numéro au dossier.')}"`}><input type="checkbox" id="ac-sms"${smsOk ? ' checked' : ' disabled'}> SMS</label><span class="sf-petit sf-mut">${!SF.smsPret() ? 'SMS non configuré' : num ? 'au ' + esc(num) + (smsOk ? '' : ' (fixe)') : 'sans numéro'}</span></div>`
        + (en.sms ? `<div class="sf-bulle is-out sf-ap-sms"><div class="sf-bulle-t">${esc(en.sms)}</div></div>` : '') + '</section></div>',
      actions: [{ txt: 'Annuler', a: 'fermer' }, { txt: 'Envoyer l’accès', primaire: true, a: g => {
        const mail = g.el.querySelector('#ac-mail').checked;
        const sms = g.el.querySelector('#ac-sms').checked;
        if (!mail && !sms) { SF.toast('Cochez l’e-mail ou le SMS.', true); return; }
        const gen = SF.gen();
        return SF.api('POST', `/countdown/projets/${+S.v.countdown.id}/acces`, { mail, sms }).then(r => {
          g.fermer();
          if (!SF.encore(gen)) return;
          S.cd = r;
          maj('app', 'cd');
          const dit = [mail ? 'e-mail : ' + (r.mail === 'ok' ? 'parti' : 'non parti (' + (r.mail || 'échec') + ')') : '', sms ? 'SMS : ' + (r.sms === 'ok' ? 'parti' : 'non parti (' + (r.sms || 'échec') + ')') : ''].filter(Boolean);
          SF.toast('Accès — ' + dit.join(' · ') + (r.avertissement ? ' · ' + r.avertissement : ''), (mail && r.mail !== 'ok') || (sms && r.sms !== 'ok'));
          relireFil();
        }, e => { throw new Error(dire(e)); });
      } }],
    });
    return f;
  }
  function formateur(b) {
    const nom = b.dataset.nom;
    b.disabled = true; b.classList.add('is-busy');
    const g = SF.gen();
    const st = S;
    SF.api('POST', '/formation/envoyer', { role: 'f', nom }).then(() => {
      SF.toast(`Lien envoyé à ${nom}.`);
      return lireFormation(st).then(() => { if (SF.encore(g)) maj('form'); });
    }, e => {
      if (b.isConnected) { b.disabled = false; b.classList.remove('is-busy'); }
      SF.toast(e.code === 'sans_smtp' ? 'L’e-mail n’est pas connecté : le lien n’est pas parti.' : e.code === 'adresse' ? 'Adresse e-mail du formateur illisible.' : dire(e), true);
    });
  }
  function relireFil() {
    const g = SF.gen();
    return SF.api('GET', apiId() + '/fil').then(r => { if (SF.encore(g)) { appliquerFil(r); maj('fil'); } }, () => {});
  }

  /* --- les lectures ---------------------------------------------------------------------------------------------- */
  // Les lectures écrivent dans l'état `st` de LEUR dossier (un autre dossier ouvert entre-temps n'est pas touché).
  function lireFormation(st) {
    return SF.api('GET', '/formation/suivi').then(r => {
      st.fo = { blocs: r.blocs || [], cand: (r.candidats || []).find(c => c.nom === st.v.dossier.nom) || null };
      st.foErr = null;
    }, e => { st.fo = null; st.foErr = 'Formation illisible : ' + e.message; });
  }
  function lireCountdown(st) {
    const cd = st.v.countdown;
    if (!cd) return Promise.resolve();
    return SF.api('GET', `/countdown/projets/${+cd.id}`).then(r => { st.cd = r; st.cdErr = null; }, e => { st.cd = null; st.cdErr = 'Countdown illisible : ' + e.message; });
  }

  // Les saisies (message du fil, résumé d'une case) survivent à un nouveau rendu de leur carte (un geste ailleurs).
  document.addEventListener('input', e => {
    if (!S || !e.target.closest || !e.target.closest('.sf-d')) return;
    const t = e.target;
    if (t.dataset.resume) S.res[t.dataset.resume] = t.value;
    else if (t.id === 'sf-c-objet' && S.compose) S.br[S.compose].objet = t.value;
    else if (t.id === 'sf-c-texte' && S.compose) {
      S.br[S.compose].texte = t.value;
      const c = $('sf-c-compte');
      if (c) c.textContent = compteSms(t.value);
    }
  });

  SF.vue('dossier', params => {
    const id = parseInt(params.get('id') || '', 10);
    if (!(id > 0)) { SF.entete('Dossiers en ouverture', 'Le dossier', ''); $('page').innerHTML = '<div class="vide">Aucun dossier choisi.</div>'; return; }
    const g = SF.gen();
    return SF.api('GET', '/dossiers/' + id).then(v => {
      if (!SF.encore(g)) return;
      S = { id, v, fil: [], cd: null, cdErr: null, fo: null, foErr: null, compose: null, br: { email: { objet: '', texte: '' }, sms: { objet: '', texte: '' }, note: { objet: '', texte: '' } }, res: {}, filTout: false, crmErreur: null };
      appliquer(v);
      return Promise.all([lireCountdown(S), lireFormation(S)]).then(() => {
        if (!SF.encore(g)) return;
        rendre();
        SF.ACT = { cocher, decocher, presence, resume, montant, depart, precedente, arreter, rouvrir, valider, premier, compose, ecrire, envoyer, copier, acces, formateur,
          filTout: () => { S.filTout = true; maj('fil'); } };
        if (params.get('valider') === '1' && v.courante && v.dossier.statut === 'ouvert') {
          history.replaceState(history.state, '', '#dossier?id=' + id);
          valider(document.querySelector('[data-a="valider"]'));
        } else if (params.get('premier') === '1' && v.premierMail && v.premierMail.aEnvoyer) {
          history.replaceState(history.state, '', '#dossier?id=' + id);
          premier(document.querySelector('[data-a="premier"]'));
        }
      });
    }, e => {
      if (e.status === 404 && SF.encore(g)) { SF.entete('Dossiers en ouverture', 'Le dossier', ''); $('page').innerHTML = '<div class="vide">Ce dossier n’existe pas.</div>'; return; }
      throw e;
    });
  }, { large: true });
})();
