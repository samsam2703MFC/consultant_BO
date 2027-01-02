// Maquette « Le marketing par le calendrier de l'année » (01/01/2027, demande de Sam).
// Rien n'est codé : ce fichier ne porte que le balisage des écrans « après », posé dans la vraie coque du Marketing.
//
// Règles tenues (docs/DESIGN_SYSTEM.md et les retours de Sam) : rectangles aux coins arrondis, jamais de pilule ;
// aucune bande de couleur sur le bord d'une vignette ; peu de texte ; l'état se dit par la couleur du texte ;
// pas de phrase qui redit les chiffres du tableau ; interface en français, apostrophes typographiques, pas d'emoji.

const CSS = `
.mq{font:inherit;color:var(--ink)}
.mq h2{margin:0 0 2px;font-size:19px;letter-spacing:-.01em;color:var(--ink);font-weight:600}
.mq__sous{margin:0 0 16px;color:var(--muted);font-size:13px}
.mq__carte{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin-bottom:14px}
.mq__lab{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);margin:0 0 10px;font-weight:600}
.mq__note{margin:10px 0 0;font-size:12.5px;color:var(--muted);line-height:1.55}
.mq__note b{font-weight:600;color:var(--muted-2)}

/* ── l'agent : portrait, poste, question ─────────────────────────────── */
.mq__agent{display:flex;gap:14px;align-items:flex-start}
.mq__port{width:54px;height:54px;border-radius:12px;background:var(--chip);flex:0 0 auto;overflow:hidden}
.mq__port img{width:100%;height:100%;object-fit:cover}
.mq__qui{font-size:12px;color:var(--faint);margin:0 0 2px}
.mq__q{margin:0 0 12px;font-size:17px;line-height:1.35}
.mq__q.petit{font-size:15px;line-height:1.45}
.mq__rep{display:flex;gap:9px;flex-wrap:wrap;margin-top:2px}
.mq__rep button{border:1px solid var(--line);border-radius:10px;background:#fff;padding:9px 14px;font:inherit;font-size:13.5px;color:var(--ink)}
.mq__rep button.is-on{border-color:var(--accent);color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__fait{display:flex;gap:10px;align-items:baseline;padding:7px 0;border-top:1px solid var(--row-line);font-size:13.5px}
.mq__fait span:first-child{color:var(--muted);min-width:150px}

/* ── la frise de l'année : 12 mois, quelques lignes ───────────────────── */
.mq__an{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px 12px;margin-bottom:14px}
.mq__grille{display:grid;grid-template-columns:142px repeat(12,1fr);gap:0 3px;align-items:stretch}
.mq__mois{font-size:10.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);text-align:center;padding:0 0 7px;font-weight:600}
.mq__ligne{font-size:11px;color:var(--muted);display:flex;align-items:center;padding:5px 10px 5px 0;white-space:nowrap}
.mq__case{min-height:30px;border-radius:7px;margin:2px 0;display:flex;align-items:center;justify-content:center;
  font-size:11.5px;line-height:1.15;text-align:center;padding:3px 4px;color:var(--muted-2);background:var(--paper);border:1px solid transparent}
.mq__case.vide{background:transparent}
.mq__case.op{background:#fff;border-color:var(--line);color:var(--ink)}
.mq__case.op.is-on{border-color:var(--accent);color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__case.trou{border:1px dashed var(--pill-line);color:var(--faint);background:transparent}
.mq__case.camp{background:#fff;border-color:var(--line);color:var(--muted-2);font-weight:500}
.mq__case.camp.is-on{border-color:var(--accent);color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__case.fil{background:var(--total-line);border-color:var(--line);color:var(--muted)}
.mq__sep{grid-column:1 / -1;height:1px;background:var(--row-line);margin:4px 0}

/* ── tableaux compacts : l'état se dit par la couleur du texte ────────── */
.mq table{width:100%;border-collapse:collapse;font-size:13px}
.mq thead th{text-align:left;font-size:10.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);
  font-weight:600;padding:0 10px 8px;background:var(--table-head)}
.mq thead th.num,.mq td.num{text-align:right}
.mq tbody td{padding:9px 10px;border-top:1px solid var(--row-line);vertical-align:top}
.mq tbody tr.is-on td{background:#FCF6F7}
.mq tfoot td{padding:9px 10px;border-top:1px solid var(--line);background:var(--total-line);color:var(--muted)}
.mq .nom{font-weight:600}
.mq .ok{color:var(--green)}
.mq .no{color:var(--danger)}
.mq .att{color:var(--prize-ink)}
.mq .gris{color:var(--muted)}
.mq .faible{color:var(--faint)}
.mq__pt{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--green);margin-right:7px;vertical-align:1px}
.mq__pt.att{background:var(--prize)}
.mq__pt.no{background:var(--danger)}
.mq__pt.off{background:var(--faint)}

/* ── deux colonnes, la fiche de droite ───────────────────────────────── */
.mq__deux{display:grid;grid-template-columns:1.3fr .95fr;gap:16px;align-items:start}
.mq__deux>*{min-width:0}
.mq__deux--large{grid-template-columns:1.62fr .85fr}
.mq__fiche{background:var(--total-line);border:1px solid var(--line);border-radius:14px;padding:15px 17px}
.mq .mq__fiche h3{margin:0 0 11px;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);font-weight:600}
.mq__l{display:flex;justify-content:space-between;gap:12px;padding:6px 0;font-size:13px;border-top:1px solid var(--row-line)}
.mq__l:first-of-type{border-top:0}
.mq__l b{font-weight:600;text-align:right}

/* ── l'escalier : année, opération, surfaces, pièces ─────────────────── */
.mq__pas{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:14px}
.mq__semaines{display:grid;grid-template-columns:repeat(13,1fr);gap:5px}
.mq__sem{border:1px solid var(--line);border-radius:6px;background:#fff;padding:7px 6px 8px;min-width:0;
  display:flex;flex-direction:column;overflow-wrap:break-word}
.mq__sem .n{font-size:9px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);margin:0 0 4px}
.mq__sem .t{font-size:10.5px;font-weight:600;line-height:1.25;margin:0 0 3px;letter-spacing:-.01em}
.mq__sem .p{font-size:10.5px;color:var(--muted);line-height:1.25;margin:0 0 auto}
.mq__sem .j{align-self:flex-start;font-size:10px;font-weight:600;color:var(--accent);
  border:1px solid var(--accent);border-radius:4px;padding:0 4px;line-height:15px;margin-top:8px}
.mq__sem .j.gris{color:var(--faint);border-color:var(--line)}
.mq__sem.is-pic{border-color:#d9c2c6}
.mq__sem.is-on{border-color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__etape{border:1px solid var(--line);border-radius:12px;background:#fff;padding:12px 14px}
.mq__etape.is-on{border-color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__etape .n{width:20px;height:20px;border-radius:6px;border:1px solid var(--line);display:inline-flex;align-items:center;
  justify-content:center;font-size:11px;color:var(--faint);margin-bottom:8px}
.mq__etape.is-on .n{border-color:var(--accent);color:var(--accent)}
.mq__etape .t{font-size:13.5px;font-weight:600;margin:0 0 3px}
.mq__etape .d{font-size:12px;color:var(--muted);margin:0;line-height:1.45}

/* ── la barre d'action d'un écran ────────────────────────────────────── */
.mq__barre{display:flex;gap:10px;align-items:center;margin:0 0 14px}
.mq__btn{border:1px solid var(--accent);background:var(--accent);color:#fff;border-radius:10px;padding:9px 16px;font:inherit;font-size:13.5px}
.mq__btn.sec{background:#fff;color:var(--muted-2);border-color:var(--line)}
.mq__titre{display:flex;align-items:baseline;gap:12px;margin:0 0 3px}
.mq__titre .d{font-size:13px;color:var(--muted)}

/* ── les surfaces : une vignette par surface, filet tout autour ──────── */
.mq__surf{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}
.mq__trois{display:grid;grid-template-columns:repeat(3,1fr);gap:0 18px}
.mq__colonnes{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;align-items:start}
.mq__colonnes>*{min-width:0;margin-bottom:0}
.mq__trois .mq__fait{display:block}
.mq__trois .mq__fait span:first-child{display:block;min-width:0;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);margin-bottom:2px}
.mq__s{border:1px solid var(--line);border-radius:12px;background:#fff;padding:12px 13px}
.mq__s .t{font-size:13px;font-weight:600;margin:0 0 2px}
.mq__s .f{font-size:11.5px;color:var(--faint);margin:0 0 8px}
.mq__s .v{font-size:13px;margin:0}
`

/**
 * Le rail du « après » : mêmes entrées, mêmes icônes (on recopie les vraies, par leur libellé actuel),
 * mais rangées par la campagne commerciale du trimestre et non par canal.
 *   [libellé voulu, entrée réelle dont on reprend l'icône]
 * L'entrée allumée est donnée écran par écran (champ `actif` de capturer.cjs).
 */
const RAIL_APRES = [
  ['Le trimestre', [['Campagne commerciale', 'Campagnes'], ['Calendrier de l’année', 'Calendrier marketing'],
    ['Tableau de bord', 'Tableau de bord'], ['Médiathèque', 'Médiathèque']]],
  ['Les opérations', [['Opérations', 'Grille Instagram'], ['Actions & promos', 'Offres'],
    ['Bingo & fidélité', 'Fidélité & CRM'], ['Lots à valider', 'Contrôle des publications']]],
  ['Les surfaces', [['Réseaux sociaux', 'Calendrier éditorial'], ['Écrans magasin', 'Marketing en magasin'],
    ['Imprimés & bâches', 'Imprimés'], ['Newsletter & SMS', 'Formulaires de leads'], ['Publicités Meta', 'Publicités Meta']]],
  ['Mesure', [['Retour par opération', 'Performance'], ['Fonds marketing', 'Fonds marketing'], ['Bilan des boutiques', 'Bilan des boutiques']]],
  ['Administration', [['Agents IA & droits', 'Espace franchisé'], ['Paramètres & connexions', 'Paramètres & connexions']]],
]

// ── Les opérations de l'année, posées pour la maquette (exemple, sauf la galette) ──
const AN = [
  // Les quatre saisons de 13 semaines du bingo (shared/src/data/fidelite_bingo.json) : ce sont les trimestres.
  ['Campagne commerciale', [
    [1, 2, 'Hiver 26‑27 · 13 sem.', 'camp is-on'], [3, 3, 'Printemps 27 · 13 sem.', 'camp'],
    [6, 3, 'Été 27 · 13 sem.', 'camp'], [9, 3, 'Automne 27 · 13 sem.', 'camp'], [12, 1, 'Hiver 27‑28', 'camp'],
  ]],
  ['Temps forts', [
    [1, 1, 'Galette des rois', 'on'], [2, 1, 'Valentin, Carnaval'], [3, 1, 'Pâques'], [4, 1, 'à combler', 'trou'],
    [5, 1, 'Fête des mères'], [6, 2, 'L’été à emporter'], [8, 1, 'à combler', 'trou'], [9, 1, 'La rentrée'],
    [10, 1, 'Halloween'], [11, 1, 'L’Avent, le cougnou'], [12, 1, 'Saint‑Nicolas, Noël'],
  ]],
  ['Actions & promos', [
    [1, 2, '« 2 galettes » · Chandeleur'], [3, 3, 'Menu de midi'], [6, 3, 'Glaces & boissons'],
    [9, 2, 'Bundle goûter'], [11, 2, 'Bons de commande'],
  ]],
  ['Toujours là', [[1, 12, 'Pain, viennoiserie, traiteur · les posts du quotidien, les écrans, le webshop — un lot par mois', 'fil']]],
]

function frise() {
  const MOIS = ['janv.', 'févr.', 'mars', 'avril', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
  let h = '<div class="mq__an"><div class="mq__grille">'
  h += '<div></div>' + MOIS.map((m) => `<div class="mq__mois">${m}</div>`).join('')
  for (const [nom, ops] of AN) {
    h += `<div class="mq__ligne">${nom}</div>`
    const pris = {}
    for (const [d, l, t, cl] of ops) pris[d] = [l, t, cl || 'op']
    let m = 1
    while (m <= 12) {
      if (pris[m]) {
        const [l, t, cl] = pris[m]
        h += `<div class="mq__case ${cl === 'on' ? 'op is-on' : cl}" style="grid-column:span ${l}">${t}</div>`
        m += l
      } else { h += '<div class="mq__case vide"></div>'; m += 1 }
    }
    h += '<div class="mq__sep"></div>'
  }

  return h + '</div></div>'
}

const ECRANS = {
  // ── 3 · L'ANNÉE : le calendrier marketing de 2027, d'où tout part ───────────────
  annee: `
  <div class="mq">
    <div class="mq__barre">
      <button class="mq__btn">Nouvelle opération</button>
      <button class="mq__btn sec">Faire poser l’année par le Spécialiste marketing</button>
      <span class="mq__note" style="margin:0 0 0 auto">2027 · 4 magasins · FR et NL (Halle)</span>
    </div>

    ${frise()}

    <div class="mq__carte">
      <div class="mq__agent">
        <span class="mq__port"><img src="__PORTRAIT_MKT__" alt=""></span>
        <div style="flex:1">
          <p class="mq__qui">Spécialiste marketing · MET‑22</p>
          <p class="mq__q petit">J’ai posé les quatre trimestres de 2027 sur vos ventes produit par produit, la progression de chaque magasin et le trafic de 2026. Trois choses à regarder.</p>
          <div class="mq__trois">
            <div class="mq__fait"><span>Trafic</span><span class="att">avril et août : rien de posé</span></div>
            <div class="mq__fait"><span>Fête des mères</span><span class="gris">+ 22 % de tickets, 1 seul post</span></div>
            <div class="mq__fait"><span>Gosselies</span><span class="gris">− 4 % de tickets sur l’année</span></div>
          </div>
          <div class="mq__rep" style="margin-top:12px">
            <button class="is-on">Comble les creux</button>
            <button>Montre‑moi 2026</button>
          </div>
        </div>
      </div>
    </div>

    <div class="mq__carte" style="padding:16px 8px 8px">
      <p class="mq__lab" style="padding:0 10px">Les trois prochaines</p>
      <table>
        <thead><tr><th>Opération</th><th>Dates</th><th>Met en avant</th><th class="num">Pièces</th><th>Objectif</th><th>État</th></tr></thead>
        <tbody>
          <tr class="is-on"><td class="nom">Galette des rois</td><td>29 déc → 6 janv</td><td class="gris">Galette frangipane, pommes</td><td class="num">27</td><td class="gris">+ 12 % de tickets</td><td class="ok"><span class="mq__pt"></span>En cours</td></tr>
          <tr><td class="nom">Carnaval</td><td>3 → 9 févr</td><td class="gris">Beignets, gaufres</td><td class="num">16</td><td class="gris">+ 8 % de tickets</td><td class="att"><span class="mq__pt att"></span>À produire</td></tr>
          <tr><td class="nom">Saint‑Valentin</td><td>10 → 14 févr</td><td class="gris">Pâtisseries à partager</td><td class="num">18</td><td class="faible">à fixer</td><td class="faible"><span class="mq__pt off"></span>Posée</td></tr>
        </tbody>
        <tfoot><tr><td colspan="3">Reste de l’année</td><td class="num">18 opérations</td><td colspan="2">le trafic, semaine par semaine</td></tr></tfoot>
      </table>
    </div>
  </div>`,

  // ── 4 · LE TRIMESTRE : la campagne commerciale, le chef d'orchestre ────────────
  trimestre: `
  <div class="mq">
    <div class="mq__barre">
      <button class="mq__btn">Valider le trimestre</button>
      <button class="mq__btn sec">Modifier</button>
      <button class="mq__btn sec">Faire reposer par MET‑22</button>
      <span class="mq__note" style="margin:0 0 0 auto">Proposé par MET‑22 · <b class="att">à valider</b> — rien n’est produit avant votre accord</span>
    </div>

    <div class="mq__carte">
      <div class="mq__agent">
        <span class="mq__port"><img src="__PORTRAIT_MKT__" alt=""></span>
        <div style="flex:1">
          <p class="mq__qui">Spécialiste marketing · MET‑22</p>
          <p class="mq__q petit">Un trimestre a son rythme : un pic chaque week‑end, et sept jours de fête sur treize semaines. Voilà où sont les pics et le creux — à vous de valider.</p>
          <p class="mq__note" style="margin:2px 0 8px">Hiver 2026 – 2027 · 13 semaines, du 23 novembre au 21 février · tirage du bingo le 22 février</p>
          <div class="mq__trois">
            <div class="mq__fait"><span>Le pic de la semaine</span><span class="gris">samedi et dimanche</span></div>
            <div class="mq__fait"><span>Les pointes</span><span class="gris">S5 Noël, S7 Épiphanie</span></div>
            <div class="mq__fait"><span>Le creux</span><span class="att">S8 à S10, sans fête</span></div>
          </div>
        </div>
      </div>
    </div>

    <div class="mq__carte">
      <p class="mq__lab">Les treize semaines · un jour spécifique par semaine</p>
      <div class="mq__semaines">
        <div class="mq__sem is-pic"><p class="n">S1</p><p class="t">Le cougnou est là</p><p class="p">1er dimanche de l’Avent</p><span class="j">29/11</span></div>
        <div class="mq__sem is-pic"><p class="n">S2</p><p class="t">Saint-Nicolas</p><p class="p">spéculoos et massepain</p><span class="j">06/12</span></div>
        <div class="mq__sem"><p class="n">S3</p><p class="t">Le chocolat chaud</p><p class="p">produit de la semaine</p><span class="j gris">sam‑dim</span></div>
        <div class="mq__sem"><p class="n">S4</p><p class="t">Le pain d’épices</p><p class="p">produit de la semaine</p><span class="j gris">sam‑dim</span></div>
        <div class="mq__sem is-pic"><p class="n">S5</p><p class="t">Noël</p><p class="p">la bûche</p><span class="j">25/12</span></div>
        <div class="mq__sem is-on"><p class="n">S6</p><p class="t">Nouvel An</p><p class="p">les petits fours</p><span class="j">01/01</span></div>
        <div class="mq__sem is-pic"><p class="n">S7</p><p class="t">Épiphanie</p><p class="p">la galette des rois</p><span class="j">06/01</span></div>
        <div class="mq__sem"><p class="n">S8</p><p class="t">Le bon pain</p><p class="p">produit de la semaine</p><span class="j gris">sam‑dim</span></div>
        <div class="mq__sem"><p class="n">S9</p><p class="t">Blue Monday</p><p class="p">un éclair pour le moral</p><span class="j gris">sam‑dim</span></div>
        <div class="mq__sem"><p class="n">S10</p><p class="t">Le croissant</p><p class="p">produit de la semaine</p><span class="j gris">sam‑dim</span></div>
        <div class="mq__sem is-pic"><p class="n">S11</p><p class="t">Chandeleur</p><p class="p">les crêpes</p><span class="j">02/02</span></div>
        <div class="mq__sem is-pic"><p class="n">S12</p><p class="t">Saint-Valentin</p><p class="p">beignets de Mardi gras</p><span class="j">14/02</span></div>
        <div class="mq__sem"><p class="n">S13</p><p class="t">La tarte du dimanche</p><p class="p">produit de la semaine</p><span class="j gris">sam‑dim</span></div>
      </div>
      <p class="mq__note" style="padding:0 2px">Sept semaines ont leur <b>jour de fête</b>, daté. Les six autres tiennent sur le <b>produit de la semaine</b>,
        et le pic reste le <b>samedi‑dimanche</b>. C’est sur ces jours que se posent les posts, les écrans et les offres —
        pas sur une date choisie au hasard. Les treize semaines sont celles de la carte de bingo de la saison.</p>
    </div>

    <div class="mq__colonnes">
      <div class="mq__fiche">
        <h3>Le bingo de la saison</h3>
        <div class="mq__l"><span>Une case</span><b>par semaine, dès 10 € d’achats</b></div>
        <div class="mq__l"><span>Un bon</span><b>toutes les 3 cases — 2 €</b></div>
        <div class="mq__l"><span>13 / 13</span><b>le super bon — 10 €</b></div>
        <div class="mq__l"><span>Les points</span><b class="gris">× 2 la semaine où la case est cochée</b></div>
        <div class="mq__l"><span>Les quatre bons</span><b class="gris">Avent, Rois, hiver, carte pleine</b></div>
        <p class="mq__note">Valeurs de départ, à valider. Les quatre saisons du bingo <b>sont</b> les quatre trimestres : même découpage, mêmes treize semaines.</p>
      </div>

      <div class="mq__fiche">
        <h3>La gamme du trimestre</h3>
        <div class="mq__l"><span>Fêtes</span><b>cougnou, spéculoos, bûche, petits fours, galette</b></div>
        <div class="mq__l"><span>Semaines creuses</span><b>chocolat chaud, pain d’épices, pain, éclair, croissant, tarte</b></div>
        <div class="mq__l"><span>Février</span><b>crêpes, beignets de Mardi gras</b></div>
        <div class="mq__l"><span>Photos</span><b class="gris">médiathèque TF Buddy, détourées</b></div>
        <p class="mq__note">Un produit par semaine : c’est lui qu’on met en avant sur toutes les surfaces de la semaine.</p>
      </div>

      <div class="mq__fiche">
        <h3>Ce qui en descend</h3>
        <div class="mq__l"><span>Opérations</span><b>4 — Noël, Nouvel An, Galette, Saint‑Valentin</b></div>
        <div class="mq__l"><span>Actions &amp; promos</span><b>5, dont 4 bons du bingo</b></div>
        <div class="mq__l"><span>Surfaces par opération</span><b>9</b></div>
        <div class="mq__l"><span>Pièces à produire</span><b>environ 150 sur le trimestre</b></div>
        <div class="mq__l"><span>Décors IA</span><b>4 — un par opération</b></div>
        <p class="mq__note">Rien n’est produit tant que le trimestre n’est pas validé.</p>
      </div>
    </div>

    <div class="mq__carte">
      <p class="mq__lab">Actions &amp; promotions · Happy Promotion, le module promotions de TF Buddy</p>
      <table>
        <thead><tr><th>ACTION</th><th>TYPE</th><th>PRODUITS</th><th>QUAND</th><th>RELIÉE À</th><th>ÉTAT</th></tr></thead>
        <tbody>
          <tr><td class="nom">« 2 galettes, la 3ᵉ offerte »</td><td class="gris">X achetés = Y</td><td class="gris">Galette frangipane, pommes</td><td>S6 → S7</td><td>Galette des rois</td><td class="ok"><span class="mq__pt ok"></span>Reliée</td></tr>
          <tr><td class="nom">Bon des Rois — 2 €</td><td class="gris">Campagne de bons</td><td class="gris">tous</td><td>dès 3 cases</td><td>Bingo · S7</td><td class="ok"><span class="mq__pt ok"></span>Reliée</td></tr>
          <tr><td class="nom">Menu de midi</td><td class="gris">Bundle</td><td class="gris">Sandwich, boisson, dessert</td><td class="gris">midi, en semaine</td><td class="gris">Toujours là</td><td class="ok"><span class="mq__pt ok"></span>Reliée</td></tr>
          <tr><td class="nom">La crêpe du 2 février</td><td class="gris">Remise programmée</td><td class="gris">Crêpes</td><td>S11</td><td class="att">Chandeleur — opération à créer</td><td class="att"><span class="mq__pt att"></span>À relier</td></tr>
          <tr><td class="nom">Bon carte pleine — 10 €</td><td class="gris">Campagne de bons</td><td class="gris">tous</td><td>13 / 13</td><td>Bingo · tirage 22/02</td><td class="ok"><span class="mq__pt ok"></span>Reliée</td></tr>
        </tbody>
        <tfoot><tr><td colspan="5">Les actions viennent de TF Buddy : on les relie, on ne les ressaisit pas</td><td class="nom">5</td></tr></tfoot>
      </table>
      <p class="mq__note" style="padding:0 10px 4px">Cinq sortes côté TF Buddy : <b>bundle</b>, <b>X achetés = Y</b>,
        <b>remise quantité</b>, <b>remise programmée</b> et <b>campagne de bons</b>. Seules « X achetés = Y » et
        « remise programmée » portent des dates : un bundle se règle par jour et par heure, une remise quantité n’a
        aucune date. <b>TF Buddy n’a aucun champ qui rattache une promotion à une opération</b> — c’est donc le
        marketing qui garde le lien, et la promotion reste écrite une seule fois, chez TF Buddy.</p>
    </div>
  </div>`,

  // ── 4 · L'AGENT pose l'année, une question à la fois ───────────────────────────
  agent: `
  <div class="mq mq__deux">
    <div>
      <div class="mq__carte">
        <div class="mq__agent">
          <span class="mq__port"><img src="__PORTRAIT_MKT__" alt=""></span>
          <div style="flex:1">
            <p class="mq__qui">Spécialiste marketing · MET‑22</p>
            <p class="mq__q">Sur ce trimestre, combien de jours spécifiques tenir ?</p>
            <div class="mq__rep">
              <button>Les 7 jours de fête</button>
              <button class="is-on">Les 7 fêtes + un produit les 6 autres semaines</button>
              <button>Deux par semaine</button>
              <button>Je les pose moi‑même</button>
            </div>
            <p class="mq__note">L’hiver a sept jours de fête sur treize semaines. Les six autres, je propose un produit de la semaine, pour que chaque semaine ait son jour spécifique — c’est déjà ce que fait la carte de bingo. Le pic du week‑end ne se décide pas : il est là chaque semaine.</p>
          </div>
        </div>
      </div>

      <div class="mq__carte">
        <p class="mq__lab">Déjà répondu</p>
        <div class="mq__fait"><span>Le trimestre</span><span>Hiver 2026 – 2027 · 13 semaines</span></div>
        <div class="mq__fait"><span>Les magasins</span><span>Halle, Corbais, Sombreffe, Gosselies</span></div>
        <div class="mq__fait"><span>Les langues</span><span>FR partout, NL à Halle</span></div>
        <div class="mq__fait"><span>Ce qu’on reprend</span><span>Les fêtes, et ce qui a marché l’hiver dernier</span></div>
        <div class="mq__fait"><span>Ce qu’on vise</span><span>Le trafic en magasin, semaine par semaine</span></div>
        <div class="mq__fait"><span>Les surfaces d’office</span><span>Facebook, Instagram, écrans, webshop</span></div>
        <p class="mq__note">Une question à la fois. On revient en arrière à tout moment. <b>MET‑22 propose, vous validez</b> : rien n’est produit tant que le trimestre n’est pas validé. Les quatre trimestres se posent l’un après l’autre.</p>
      </div>
    </div>

    <div>
    <div class="mq__fiche" style="margin-bottom:14px">
      <h3>Ce que je regarde pour la poser</h3>
      <div class="mq__l"><span>Produits vendus en 2026</span><b>référence par référence</b></div>
      <div class="mq__l"><span>Progression des magasins</span><b>CA et tickets, mois par mois</b></div>
      <div class="mq__l"><span>Trafic</span><b>tickets par jour et par heure</b></div>
      <div class="mq__l"><span>Expérience client</span><b>avis Google, note et verbatims</b></div>
      <p class="mq__note"><b>Mon KPI principal : le trafic et l’expérience client.</b> Le chiffre d’affaires suit ; une opération qui vend sans faire entrer personne ne compte pas comme une réussite.</p>
    </div>

    <div class="mq__fiche">
      <h3>Le trimestre qui se dessine</h3>
      <div class="mq__l"><span>Jours spécifiques</span><b>13 — 7 fêtes, 6 produits</b></div>
      <div class="mq__l"><span>Opérations</span><b>4</b></div>
      <div class="mq__l"><span>Actions &amp; promos reliées</span><b>5</b></div>
      <div class="mq__l"><span>Semaines sans fête</span><b class="att">6 — dont 3 en janvier</b></div>
      <div class="mq__l"><span>Pièces à produire</span><b>environ 150 sur le trimestre</b></div>
      <div class="mq__l"><span>Décors IA à payer</span><b>4 — un par opération</b></div>
      <div class="mq__l"><span>Photos produits</span><b class="gris">prises dans la médiathèque</b></div>
      <p class="mq__note">Le décor se paie une fois par opération ; les 27 pièces s’en déduisent par recadrage. Les produits ne sont jamais redessinés : c’est la photo détourée de la fiche TF Buddy qui est posée dessus.</p>
    </div>
    </div>
  </div>`,

  // ── 5 · UNE OPÉRATION : la structure, toujours la même ─────────────────────────
  operation: `
  <div class="mq">
    <p class="mq__sous" style="margin-top:2px">29 décembre → 6 janvier · 4 magasins · FR et NL — la même fiche pour toutes les opérations de l’année.</p>

    <div class="mq__pas">
      <div class="mq__etape"><span class="n">1</span><p class="t">Le trimestre</p><p class="d">La campagne commerciale · Hiver 26‑27</p></div>
      <div class="mq__etape is-on"><span class="n">2</span><p class="t">L’opération</p><p class="d">Un brief : produits, message, dates</p></div>
      <div class="mq__etape"><span class="n">3</span><p class="t">Les surfaces</p><p class="d">Où elle se voit, et en quel format</p></div>
      <div class="mq__etape"><span class="n">4</span><p class="t">Le lot</p><p class="d">Les pièces produites, validées une par une</p></div>
    </div>

    <div class="mq__deux" style="margin-bottom:14px">
      <div class="mq__carte" style="margin:0">
        <div class="mq__agent">
          <span class="mq__port"><img src="__PORTRAIT_MKT__" alt=""></span>
          <div style="flex:1">
            <p class="mq__qui">Spécialiste marketing · MET‑22</p>
            <p class="mq__q petit">Il manque la promo caisse. L’an dernier, « 2 galettes » a fait 18 % des tickets galette — et c’est du trafic, pas seulement du panier.</p>
            <div class="mq__rep">
              <button class="is-on">Prépare‑la</button>
              <button>Sans promo</button>
              <button>Montre‑moi l’an dernier</button>
            </div>
          </div>
        </div>
      </div>

      <div class="mq__fiche">
        <h3>Le brief</h3>
        <div class="mq__l"><span>Produits</span><b>Galette frangipane, pommes</b></div>
        <div class="mq__l"><span>Message</span><b>Décompte, puis « en magasin »</b></div>
        <div class="mq__l"><span>Le grand jour</span><b>6 janvier</b></div>
        <div class="mq__l"><span>Dégustations</span><b>2 et 3 janvier</b></div>
        <div class="mq__l"><span>Ouverture</span><b>1er et 3 janvier</b></div>
        <div class="mq__l"><span>Prix, magasin</span><b class="gris">jamais sur le visuel</b></div>
        <div class="mq__l"><span>Objectif</span><b>+ 12 % de tickets sur 9 jours</b></div>
      </div>
    </div>

    <div>
      <div>
        <div class="mq__carte" style="padding:16px 8px 8px">
          <p class="mq__lab" style="padding:0 10px">Les surfaces</p>
          <table>
            <thead><tr><th>Surface</th><th>Pièces</th><th>Format</th><th>Qui la fait</th><th>État</th></tr></thead>
            <tbody>
              <tr><td class="nom">Facebook</td><td>9 posts</td><td class="gris">1080 × 1350</td><td class="gris">MET‑26</td><td class="ok"><span class="mq__pt"></span>9 prêts</td></tr>
              <tr><td class="nom">Instagram</td><td>9 stories</td><td class="gris">1080 × 1920</td><td class="gris">MET‑26</td><td class="ok"><span class="mq__pt"></span>9 prêts</td></tr>
              <tr><td class="nom">Films au trait</td><td>9 films</td><td class="gris">720 × 1280</td><td class="gris">MET‑26 · régie</td><td class="ok"><span class="mq__pt"></span>9 rendus</td></tr>
              <tr><td class="nom">Écrans magasin</td><td>4 boucles</td><td class="gris">1920 × 1080</td><td class="gris">Régie</td><td class="att"><span class="mq__pt att"></span>À programmer</td></tr>
              <tr><td class="nom">Bâche vitrine</td><td>1 par magasin</td><td class="gris">100 × 150 cm</td><td class="gris">Imprimés</td><td class="att"><span class="mq__pt att"></span>À valider</td></tr>
              <tr><td class="nom">Leaflet A5</td><td>1 par magasin</td><td class="gris">A5, FR et NL</td><td class="gris">Imprimés</td><td class="faible"><span class="mq__pt off"></span>Pas demandé</td></tr>
              <tr><td class="nom">Newsletter</td><td>1 envoi</td><td class="gris">e‑mail</td><td class="gris">MET‑22</td><td class="att"><span class="mq__pt att"></span>Brouillon</td></tr>
              <tr><td class="nom">Webshop</td><td>1 bandeau</td><td class="gris">2000 × 600</td><td class="gris">MET‑22</td><td class="ok"><span class="mq__pt"></span>En ligne</td></tr>
              <tr><td class="nom">Caisse</td><td>1 promo</td><td class="gris">TF Buddy</td><td class="gris">MET‑22</td><td class="faible"><span class="mq__pt off"></span>Aucune</td></tr>
            </tbody>
            <tfoot><tr><td colspan="4">Une photo détourée, un décor : tout le reste est un recadrage</td><td class="nom">27 pièces</td></tr></tfoot>
          </table>
          <p class="mq__note" style="padding:0 10px 4px">La <b>bâche</b> passe par l’imprimeur : elle se valide avant les autres surfaces. Le même visuel sert au post (1080 × 1350), à la story et à l’écran (1080 × 1920) et à la bâche (100 × 150 cm).</p>
        </div>
      </div>
    </div>
  </div>`,

  // ── 6 · LE LOT : ce que l'agent a produit, validé une pièce à la fois ──────────
  lot: `
  <div class="mq">
    <p class="mq__sous" style="margin-top:2px">Galette des rois · 27 pièces, 9 jours, 4 magasins — rien ne part sans votre accord : vous validez pièce par pièce, ou tout un jour d’un coup.</p>

    <div class="mq__surf" style="margin-bottom:14px">
      <div class="mq__s"><p class="t">Prêtes</p><p class="f">validées par vous</p><p class="v ok">18</p></div>
      <div class="mq__s"><p class="t">À valider</p><p class="f">en attente</p><p class="v att">6</p></div>
      <div class="mq__s"><p class="t">À refaire</p><p class="f">refusées</p><p class="v no">1</p></div>
      <div class="mq__s"><p class="t">Pas demandées</p><p class="f">surfaces laissées de côté</p><p class="v faible">2</p></div>
    </div>

    <div class="mq__deux">
      <div class="mq__carte" style="padding:16px 8px 8px">
        <p class="mq__lab" style="padding:0 10px">Pièce par pièce</p>
        <table>
          <thead><tr><th>Jour</th><th>Pièce</th><th>Surface</th><th>Langue</th><th>État</th></tr></thead>
          <tbody>
            <tr><td class="gris">1er janv.</td><td class="nom">« Elle est là »</td><td class="gris">Facebook · post</td><td class="gris">FR, NL</td><td class="ok"><span class="mq__pt"></span>Validée</td></tr>
            <tr><td class="gris">1er janv.</td><td class="nom">« Elle est là »</td><td class="gris">Film au trait</td><td class="gris">FR, NL</td><td class="ok"><span class="mq__pt"></span>Validée</td></tr>
            <tr class="is-on"><td class="gris">2 janv.</td><td class="nom">Dégustation</td><td class="gris">Facebook · post</td><td class="gris">FR, NL</td><td class="att"><span class="mq__pt att"></span>À valider</td></tr>
            <tr><td class="gris">2 janv.</td><td class="nom">Dégustation</td><td class="gris">Écrans magasin</td><td class="gris">—</td><td class="att"><span class="mq__pt att"></span>À valider</td></tr>
            <tr><td class="gris">3 janv.</td><td class="nom">Ouvert aujourd’hui</td><td class="gris">Instagram · story</td><td class="gris">FR</td><td class="att"><span class="mq__pt att"></span>À valider</td></tr>
            <tr><td class="gris">6 janv.</td><td class="nom">Le grand jour<br><span class="gris" style="font-weight:400">fond trop sombre</span></td><td class="gris">Facebook · post</td><td class="gris">FR, NL</td><td class="no"><span class="mq__pt no"></span>Refusée</td></tr>
          </tbody>
        </table>
      </div>

      <div>
        <div class="mq__carte">
          <div class="mq__agent">
            <span class="mq__port"><img src="__PORTRAIT_CM__" alt=""></span>
            <div style="flex:1">
              <p class="mq__qui">Community manager · MET‑26</p>
              <p class="mq__q petit">J’ai écrit les textes FR et NL des 9 jours et rendu les 9 films. Je programme dès que vous validez.</p>
              <div class="mq__rep">
                <button class="is-on">Valider les 6</button>
                <button>Voir une par une</button>
                <button>Refaire le 6 janvier</button>
              </div>
            </div>
          </div>
        </div>
        <div class="mq__fiche">
          <h3>Ce que le lot a coûté</h3>
          <div class="mq__l"><span>Décor IA</span><b>1 — réutilisé 27 fois</b></div>
          <div class="mq__l"><span>Photos produits</span><b class="gris">médiathèque TF Buddy</b></div>
          <div class="mq__l"><span>Films rendus</span><b class="gris">régie, sans IA</b></div>
          <div class="mq__l"><span>Versé dans la médiathèque</span><b>27 pièces étiquetées</b></div>
          <p class="mq__note">Chaque pièce validée retourne dans la médiathèque avec son opération, son produit et sa saison : l’année suivante, la même opération part de là.</p>
        </div>
      </div>
    </div>
  </div>`,

  // ── 7 · QUI FAIT QUOI : les postes qui existent déjà ───────────────────────────
  agents: `
  <div class="mq">
    <p class="mq__sous" style="margin-top:2px">Aucun nouvel agent : le marketing se répartit entre trois postes de Troop déjà en place et la régie.</p>

    <div class="mq__carte" style="padding:16px 8px 8px">
      <table>
        <thead><tr><th style="width:150px">Poste</th><th style="width:66px">Code</th><th>Dans le marketing, il fait</th><th style="width:180px">Il ne fait pas</th></tr></thead>
        <tbody>
          <tr class="is-on"><td class="nom">Spécialiste marketing</td><td class="gris">MET‑22</td>
            <td>L’agent du marketing : il décide <b>quoi, quand et combien</b>. Analyse les produits vendus l’an dernier, la progression de chaque magasin et le trafic ; pose le trimestre et le brief de chaque opération ; tient l’offre (promotions, bundles, bons, fidélité), la newsletter, le site public et les campagnes Meta</td>
            <td class="gris">N’écrit pas les posts, ne dessine pas</td></tr>
          <tr><td class="nom">Community manager</td><td class="gris">MET‑26</td>
            <td>Rédige les posts et crée les designs, suivant le design system : textes FR et NL, visuels, stories, films au trait ; programme, publie et répond aux commentaires et aux avis</td>
            <td class="gris">Ne publie rien sans votre accord</td></tr>
          <tr><td class="nom">Spécialiste vente</td><td class="gris">MET‑27</td>
            <td>Dit ce qui se vend : les produits à mettre en avant, le panier, les offres qui ont marché</td>
            <td class="gris">Ne produit aucune pièce</td></tr>
          <tr><td class="nom">La régie</td><td class="gris">signage</td>
            <td>Rend les films et les visuels animés, tient les boucles des écrans des magasins</td>
            <td class="gris">N’écrit aucun texte</td></tr>
        </tbody>
      </table>
      <p class="mq__note" style="padding:0 10px 4px"><b>Le franchisé</b> voit l’année et reçoit les pièces de ses magasins ; il ne change ni le calendrier ni un réglage du réseau. Ce qui est ouvert à qui se règle poste par poste dans <b>/trooper/admin/ → Accès</b>.</p>
    </div>

    <div class="mq__colonnes">
      <div class="mq__carte">
        <p class="mq__lab">Sur quoi MET‑22 est jugé</p>
        <div class="mq__fait"><span>KPI principal</span><span>Le trafic et l’expérience client</span></div>
        <div class="mq__fait"><span>Trafic</span><span>Tickets par jour, par heure, par magasin</span></div>
        <div class="mq__fait"><span>Expérience client</span><span>Avis Google : note, nombre, verbatims</span></div>
        <div class="mq__fait"><span>Ensuite seulement</span><span>Panier moyen, chiffre d’affaires, marge</span></div>
      </div>

      <div class="mq__carte">
        <p class="mq__lab">Ce qui ne change pas</p>
        <div class="mq__fait"><span>Validation</span><span>Chaque post reste validé un par un</span></div>
        <div class="mq__fait"><span>Photos</span><span>La médiathèque de TF Buddy, jamais ailleurs</span></div>
        <div class="mq__fait"><span>Produits</span><span>La vraie photo détourée, jamais redessinée</span></div>
        <div class="mq__fait"><span>Visuels</span><span>Crème, abricot, bordeaux, brun — pas de noir</span></div>
        <div class="mq__fait"><span>Prix et magasin</span><span>Hors du visuel et du texte</span></div>
      </div>
      <div class="mq__fiche">
        <h3>Ce qui disparaît</h3>
        <div class="mq__l"><span>Calendrier éditorial</span><b>supprimé — devient « Réseaux sociaux »</b></div>
        <div class="mq__l"><span>Calendrier marketing</span><b>2 mois, devient l’année et ses 4 trimestres</b></div>
        <div class="mq__l"><span>Régie des écrans</span><b class="gris">reçoit de l’opération</b></div>
        <div class="mq__l"><span>Imprimés et bâches</span><b class="gris">reçoivent de l’opération</b></div>
        <div class="mq__l"><span>Posts du quotidien</span><b class="gris">ligne « Toujours là », un lot par mois</b></div>
        <p class="mq__note">Quatre endroits où l’on pose une date aujourd’hui. Après : <b>un seul, la campagne du trimestre</b> — les autres deviennent des surfaces d’une opération.</p>
      </div>
    </div>
  </div>`,

  // ── 8 · LE RETOUR : une opération se juge au trafic, pas au seul chiffre ───────
  retour: `
  <div class="mq">
    <p class="mq__sous" style="margin-top:2px">Galette des rois · 29 décembre → 6 janvier — ce que l’opération a fait entrer, magasin par magasin.</p>

    <div class="mq__surf" style="margin-bottom:14px">
      <div class="mq__s"><p class="t">Tickets</p><p class="f">sur les 9 jours, contre 2026</p><p class="v ok">+ 14 %</p></div>
      <div class="mq__s"><p class="t">Visiteurs nouveaux</p><p class="f">première visite de l’année</p><p class="v ok">+ 9 %</p></div>
      <div class="mq__s"><p class="t">Note Google</p><p class="f">moyenne des 4 magasins</p><p class="v ok">4,6</p></div>
      <div class="mq__s"><p class="t">Panier moyen</p><p class="f">vient après le trafic</p><p class="v gris">stable</p></div>
    </div>

    <div class="mq__deux mq__deux--large">
      <div class="mq__carte" style="padding:16px 8px 8px">
        <p class="mq__lab" style="padding:0 10px">Magasin par magasin</p>
        <table>
          <thead><tr><th>Magasin</th><th class="num">Tickets</th><th class="num">vs 2026</th><th class="num">CA</th><th class="num">Avis</th><th style="width:150px">Lecture</th></tr></thead>
          <tbody>
            <tr><td class="nom">Halle</td><td class="num">2 940</td><td class="num ok">+ 19 %</td><td class="num">18 400 €</td><td class="num">4,7</td><td class="gris">Le NL a porté</td></tr>
            <tr><td class="nom">Corbais</td><td class="num">2 310</td><td class="num ok">+ 15 %</td><td class="num">14 900 €</td><td class="num">4,6</td><td class="gris">Dégustation du 3</td></tr>
            <tr><td class="nom">Sombreffe</td><td class="num">1 780</td><td class="num ok">+ 11 %</td><td class="num">10 700 €</td><td class="num">4,5</td><td class="gris">—</td></tr>
            <tr class="is-on"><td class="nom">Gosselies</td><td class="num">1 240</td><td class="num no">− 2 %</td><td class="num">7 900 €</td><td class="num att">4,2</td><td class="gris">Écrans éteints</td></tr>
          </tbody>
          <tfoot><tr><td>Les 4 magasins</td><td class="num">8 270</td><td class="num ok">+ 14 %</td><td class="num">51 900 €</td><td class="num">4,6</td><td>Objectif tenu</td></tr></tfoot>
        </table>
      </div>

      <div>
        <div class="mq__carte">
          <div class="mq__agent">
            <span class="mq__port"><img src="__PORTRAIT_MKT__" alt=""></span>
            <div style="flex:1">
              <p class="mq__qui">Spécialiste marketing · MET‑22</p>
              <p class="mq__q petit">Gosselies est le seul à ne pas avoir suivi : ses écrans sont restés éteints du 2 au 5. Je reporte la leçon sur l’année.</p>
              <div class="mq__rep">
                <button class="is-on">Écris la leçon</button>
                <button>Relancer Gosselies</button>
              </div>
            </div>
          </div>
        </div>
        <div class="mq__fiche">
          <h3>Ce qui remonte dans l’année</h3>
          <div class="mq__l"><span>Galette 2028</span><b>reconduite, 9 jours</b></div>
          <div class="mq__l"><span>À refaire</span><b>la dégustation du 3</b></div>
          <div class="mq__l"><span>À surveiller</span><b class="att">les écrans de Gosselies</b></div>
          <div class="mq__l"><span>Pièces gardées</span><b>27, dans la médiathèque</b></div>
          <p class="mq__note">La mesure revient sur le calendrier : l’opération de l’an prochain part de ce qu’a donné celle‑ci, pas d’une page blanche.</p>
        </div>
      </div>
    </div>
  </div>`,
}

module.exports = { CSS, ECRANS, RAIL_APRES }
