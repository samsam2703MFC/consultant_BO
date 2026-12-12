/* Le Suivi franchisé (12/12/2026) — les écrans « Dossiers en ouverture » (#dossiers, l'écran d'arrivée) et « Agenda des
 * ouvertures » (#agenda). Lecture seule : un clic sur une ligne, une ouverture ou un point ouvre le dossier (#dossier?id=).
 *
 * Dossiers : GET /dossiers?filtre=tous (une lecture : les nombres des trois filtres viennent de la même liste —
 * `encours` = statut ouvert, `ouverts` = statut abouti) ; le filtre est dans l'adresse (#dossiers?filtre=…), la recherche
 * (nom, ville) se fait dans le navigateur. Les indicateurs et les compteurs du rail portent sur les dossiers ouverts.
 * Agenda : GET /agenda?mois=AAAA-MM (#agenda?mois=…, défaut : le mois du serveur).
 */
(function () {
  'use strict';
  const SF = window.SF;
  const esc = SF.esc;

  /* --- Dossiers en ouverture ----------------------------------------------------------------------------------- */
  const FILTRES = [['encours', 'En cours', d => d.statut === 'ouvert'], ['ouverts', 'Ouverts', d => d.statut === 'abouti'], ['tous', 'Tous', () => true]];
  // Les colonnes fixes [clé, en-tête, largeur] ; « Prochaine action » prend le reste.
  const COLS = [['nom', 'Franchisé · lieu', 200], ['signe', 'Signé le', 70], ['ouv', 'Ouverture', 96], ['etape', 'Étape', 150],
    ['cd', 'Countdown', 104], ['fo', 'Formation', 120], ['ex', 'Examen', 96], ['app', 'Application', 92]];
  const larg = k => COLS.find(c => c[0] === k)[2];
  const cel = (k, html, cls) => `<span class="sf-c${cls ? ' ' + cls : ''}" style="width:${larg(k)}px">${html}</span>`;
  const st = (txt, ton, titre) => `<span class="sf-st sf-st--${ton}"${titre ? ` title="${esc(titre)}"` : ''}>${esc(txt)}</span>`;
  const pluriel = (n, un, plus) => n + ' ' + (n > 1 ? plus : un);
  /** Pour la recherche : minuscules, sans accents. */
  const plat = t => String(t || '').toLocaleLowerCase('fr').normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  /** La couleur de l'étape (#rgb ou #rrggbb, posée dans les réglages) ; sinon le vert de la phase Formation. */
  function teinte(c) {
    const m = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(String(c || '').trim());
    if (!m) return { fond: 'rgba(63,122,82,.12)', texte: 'var(--green)' };
    let h = m[1];
    if (h.length === 3) h = h.split('').map(x => x + x).join('');
    const [r, g, b] = [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16));
    return { fond: `rgba(${r},${g},${b},.12)`, texte: '#' + h };
  }

  function ligne(d) {
    const e = d.etape || {};
    const t = teinte(e.couleur);
    const ouv = d.ouverture
      ? `<span class="sf-j">${esc(SF.fJ(d.ouverture))}</span> <span class="sf-mut">${esc(SF.fDc(d.ouverture))}</span>`
      : '<span class="sf-mut">à dater</span>';
    const etape = `<span class="sf-etape" style="background:${t.fond};color:${t.texte}" title="${esc(e.nom || '')}">`
      + `<span class="sf-etape__n">${(+e.i || 0) + 1}/${+e.n || 0}</span><span class="sf-etape__nom">${esc(e.nom || '—')}</span></span>`;
    const cd = d.countdown;
    const countdown = !cd ? st('à créer', 'or', 'Pas encore de countdown pour ce dossier.')
      : cd.retard > 0 ? st(cd.retard + ' en retard', 'ko', `${cd.faits}/${cd.total} points faits`)
        : st('à jour', 'ok', `${cd.faits}/${cd.total} points faits` + (cd.adater ? ` · ${cd.adater} à dater` : ''));
    const fo = d.formation || {};
    const pct = fo.requis > 0 ? Math.min(100, Math.round(100 * fo.valides / fo.requis)) : 0;
    const formation = fo.requis > 0
      ? `<span class="sf-av" title="${fo.valides} blocs validés sur ${fo.requis}"><span class="sf-av__barre"><i class="${fo.valides >= fo.requis ? '' : 'is-or'}" style="width:${pct}%"></i></span><span>${fo.valides}/${fo.requis}</span></span>`
      : '<span class="sf-mut">—</span>';
    const examen = { reussi: st('réussi', 'ok'), ouvert: st('ouvert', 'neutre'), a_ouvrir: st('à ouvrir', 'or') }[d.examen] || '<span class="sf-mut">—</span>';
    const app = d.app || {};
    const application = app.appareils > 0 ? esc(pluriel(app.appareils, 'appareil', 'appareils'))
      : !cd ? '<span class="sf-mut">—</span>'
        : app.accesEnvoye ? `<span class="sf-mut" title="Accès envoyé le ${esc(SF.fD(app.accesEnvoye))}">aucun appareil</span>`
          : '<span class="sf-or">PIN pas envoyé</span>';
    return `<a class="sf-ligne is-lien" href="#dossier?id=${+d.id}">`
      + cel('nom', `<span class="sf-nom">${esc(d.nom)}</span><small class="sf-mut">${esc(d.ville || '—')}</small>`, 'sf-c--deux')
      + cel('signe', esc(SF.fDc(d.signeLe)))
      + cel('ouv', ouv) + cel('etape', etape) + cel('cd', countdown) + cel('fo', formation) + cel('ex', examen) + cel('app', application, 'sf-petit sf-app')
      + `<span class="sf-c--reste sf-petit sf-prochaine${d.prochaine ? '' : ' is-vide'}"${d.prochaine ? ` title="${esc(d.prochaine)}"` : ''}>${d.prochaine ? esc(d.prochaine) : '<span class="sf-mut">—</span>'}</span></a>`;
  }

  function kpis(k, c) {
    const kpi = (label, valeur, note, ton) => `<div class="kpi"><div class="kpi__label">${esc(label)}</div>`
      + `<div class="kpi__value${ton ? ' sf-kpi--' + ton : ''}">${esc(valeur)}</div><div class="kpi__note">${esc(note)}</div></div>`;
    const fo = k.formation || { valides: 0, requis: 0 };
    const p = k.prochaine;
    return `<section class="card sf-kpis"><div class="kpi-row">`
      + kpi('Arrivés du CRM', k.arrives30, '30 derniers jours', k.arrives30 > 0 ? 'or' : '')
      + kpi('Points en retard', k.retard, 'countdown', k.retard > 0 ? 'ko' : '')
      + kpi('En formation', +(c && c.formation) || 0, `blocs : ${fo.valides} / ${fo.requis} validés`)
      + kpi('Examens à ouvrir', k.examensAOuvrir, 'examen théorique')
      + (p ? kpi('Prochaine ouverture', SF.fJ(p.date), [p.ville || p.nom, SF.fD(p.date)].join(' · '), 'ok') : kpi('Prochaine ouverture', '—', 'aucune date'))
      + '</div></section>';
  }

  /** L'adresse de la liste : le filtre et la recherche (gardée d'un filtre à l'autre). */
  const hashDossiers = (filtre, q) => 'dossiers?filtre=' + filtre + (q.trim() ? '&q=' + encodeURIComponent(q.trim()) : '');

  SF.vue('dossiers', params => {
    const filtre = FILTRES.some(f => f[0] === params.get('filtre')) ? params.get('filtre') : 'encours';
    const g = SF.gen();
    return SF.api('GET', '/dossiers?filtre=tous').then(r => {
      SF.compteurs(r.compteurs);
      if (!SF.encore(g)) return;
      const tous = r.dossiers || [];
      const garde = FILTRES.find(f => f[0] === filtre)[2];
      const liste = tous.filter(garde);
      SF.entete('Ouvertures', 'Dossiers en ouverture',
        '<input type="search" class="sf-recherche" id="sf-q" placeholder="Rechercher…" title="Un franchisé, une ville" aria-label="Rechercher un franchisé, une ville">'
        + `<div class="seg" role="tablist">${FILTRES.map(([k, l, g]) =>
          `<button type="button" class="${k === filtre ? 'is-on' : ''}" data-a="filtre" data-f="${k}" aria-pressed="${k === filtre}">${esc(l)} <span class="sf-seg-n">${tous.filter(g).length}</span></button>`).join('')}</div>`);
      const tete = `<div class="sf-tete">${COLS.map(([k, l]) => cel(k, esc(l))).join('')}<span class="sf-c--reste">Prochaine action</span></div>`;
      document.getElementById('page').innerHTML = kpis(r.kpi || {}, r.compteurs)
        + `<section class="card sf-liste"><div class="sf-defile">${tete}<div id="sf-lignes"></div></div></section>`;
      const lignes = document.getElementById('sf-lignes');
      const montrer = q => {
        const n = plat(q.trim());
        const vus = n ? liste.filter(d => plat(d.nom + ' ' + (d.ville || '')).includes(n)) : liste;
        lignes.innerHTML = vus.length ? vus.map(ligne).join('') : '<div class="vide">Aucun dossier.</div>';
      };
      const champ = document.getElementById('sf-q');
      champ.value = params.get('q') || '';
      // La recherche va dans l'adresse sans relancer l'écran (replaceState ne déclenche pas hashchange).
      champ.addEventListener('input', () => {
        montrer(champ.value);
        history.replaceState(history.state, '', '#' + hashDossiers(filtre, champ.value));
      });
      SF.ACT.filtre = b => SF.aller(hashDossiers(b.dataset.f, champ.value));
      montrer(champ.value);
    });
  }, { large: true });

  /* --- Agenda des ouvertures ----------------------------------------------------------------------------------- */
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
  const PAR_JOUR = 4;   // au-delà, « + N » (la liste complète au survol)
  const deux = n => String(n).padStart(2, '0');
  const decaler = (a, m, n) => { const d = new Date(Date.UTC(a, m - 1 + n, 1)); return d.getUTCFullYear() + '-' + deux(d.getUTCMonth() + 1); };

  SF.vue('agenda', params => {
    const demande = /^\d{4}-(0[1-9]|1[0-2])$/.test(params.get('mois') || '') ? params.get('mois') : '';
    const g = SF.gen();
    return SF.api('GET', '/agenda' + (demande ? '?mois=' + demande : '')).then(r => {
      if (!SF.encore(g)) return;
      const [a, m] = String(r.mois).split('-').map(Number);
      const n = new Date();
      const ceMois = n.getFullYear() + '-' + deux(n.getMonth() + 1);
      const auj = ceMois + '-' + deux(n.getDate());
      SF.entete('Ouvertures', 'Agenda des ouvertures', r.mois !== ceMois ? '<button type="button" class="btn" data-a="aller" data-v="agenda">Ce mois-ci</button>' : '');
      const parJour = {};
      const ajouter = (date, html, titre) => { const k = String(date).slice(0, 10); (parJour[k] = parJour[k] || []).push([html, titre]); };
      (r.ouvertures || []).forEach(o => ajouter(o.date,
        `<a class="sf-ag-ouv" href="#dossier?id=${+o.dossierId}">Ouverture · ${esc(o.ville || o.nom)}</a>`, `Ouverture · ${o.nom}`));
      (r.points || []).forEach(p => ajouter(p.date,
        `<a class="sf-ag-pt${p.retard ? ' is-retard' : ''}${p.statut === 'done' ? ' is-fait' : ''}" href="#dossier?id=${+p.dossierId}" title="${esc(p.nom + ' · ' + p.titre + (p.retard ? ' · en retard' : p.statut === 'done' ? ' · fait' : ''))}">${esc((p.ville || p.nom) + ' · ' + p.titre)}</a>`,
        `${p.nom} · ${p.titre}`));
      const premier = (new Date(Date.UTC(a, m - 1, 1)).getUTCDay() + 6) % 7;   // lundi = 0
      const nb = new Date(Date.UTC(a, m, 0)).getUTCDate();
      let cases = '';
      for (let i = 0; i < premier; i++) cases += '<div class="sf-ag-jour is-hors"></div>';
      for (let j = 1; j <= nb; j++) {
        const k = `${r.mois}-${deux(j)}`;
        const items = parJour[k] || [];
        const reste = items.slice(PAR_JOUR);
        cases += `<div class="sf-ag-jour${k === auj ? ' is-auj' : ''}"><div class="sf-ag-num">${j}</div>`
          + items.slice(0, PAR_JOUR).map(x => x[0]).join('')
          + (reste.length ? `<span class="sf-ag-plus" title="${esc(reste.map(x => x[1]).join('\n'))}">+ ${reste.length}</span>` : '') + '</div>';
      }
      for (let i = (premier + nb) % 7; i && i < 7; i++) cases += '<div class="sf-ag-jour is-hors"></div>';
      const vide = !(r.ouvertures || []).length && !(r.points || []).length;
      document.getElementById('page').innerHTML = `<section class="card sf-agenda">`
        + `<div class="sf-ag-barre"><button type="button" class="btn sf-ag-fl" data-a="aller" data-v="agenda?mois=${decaler(a, m, -1)}" aria-label="Mois précédent">‹</button>`
        + `<h2 class="sf-ag-mois">${esc(MOIS[m - 1] + ' ' + a)}</h2>`
        + `<button type="button" class="btn sf-ag-fl" data-a="aller" data-v="agenda?mois=${decaler(a, m, 1)}" aria-label="Mois suivant">›</button>`
        + (vide ? '<span class="sf-mut sf-petit">Rien ce mois-ci.</span>' : '') + '</div>'
        + `<div class="sf-ag-grille">${JOURS.map(j => `<div class="sf-ag-tete">${j}</div>`).join('')}${cases}</div></section>`;
    });
  }, { large: true });
})();
