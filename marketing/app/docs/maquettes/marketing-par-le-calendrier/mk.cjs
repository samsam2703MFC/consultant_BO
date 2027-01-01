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
.mq__grille{display:grid;grid-template-columns:118px repeat(12,1fr);gap:0 3px;align-items:stretch}
.mq__mois{font-size:10.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);text-align:center;padding:0 0 7px;font-weight:600}
.mq__ligne{font-size:11px;color:var(--muted);display:flex;align-items:center;padding:5px 10px 5px 0;white-space:nowrap}
.mq__case{min-height:30px;border-radius:7px;margin:2px 0;display:flex;align-items:center;justify-content:center;
  font-size:11.5px;line-height:1.15;text-align:center;padding:3px 4px;color:var(--muted-2);background:var(--paper);border:1px solid transparent}
.mq__case.vide{background:transparent}
.mq__case.op{background:#fff;border-color:var(--line);color:var(--ink)}
.mq__case.op.is-on{border-color:var(--accent);color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__case.trou{border:1px dashed var(--pill-line);color:var(--faint);background:transparent}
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
 * mais rangées par le calendrier et non par canal.
 *   [libellé voulu, entrée réelle dont on reprend l'icône, entrée allumée]
 */
const RAIL_APRES = [
  ['L’année', [['Calendrier marketing', 'Calendrier marketing', true], ['Tableau de bord', 'Tableau de bord'], ['Médiathèque', 'Médiathèque']]],
  ['Les opérations', [['Opérations', 'Campagnes'], ['Offres & promos', 'Offres'], ['Lots à valider', 'Contrôle des publications']]],
  ['Les surfaces', [['Réseaux sociaux', 'Calendrier éditorial'], ['Écrans magasin', 'Marketing en magasin'],
    ['Imprimés & bâches', 'Imprimés'], ['Newsletter & SMS', 'Formulaires de leads'], ['Publicités Meta', 'Publicités Meta']]],
  ['Mesure', [['Retour par opération', 'Performance'], ['Fonds marketing', 'Fonds marketing'], ['Bilan des boutiques', 'Bilan des boutiques']]],
  ['Administration', [['Agents IA & droits', 'Fidélité & CRM'], ['Paramètres & connexions', 'Paramètres & connexions']]],
]

// ── Les opérations de l'année, posées pour la maquette (exemple, sauf la galette) ──
const AN = [
  ['Temps forts', [
    [1, 1, 'Galette des rois', 'on'], [2, 1, 'Saint-Valentin'], [3, 1, 'Carnaval'], [4, 1, 'Pâques'],
    [5, 1, 'Fête des mères'], [6, 2, 'L’été à emporter'], [8, 1, 'La rentrée'], [9, 1, 'Semaine du goût'],
    [10, 1, 'Halloween'], [11, 1, 'Saint-Nicolas'], [12, 1, 'Fêtes de fin d’année'],
  ]],
  ['Promos & offres', [
    [1, 1, 'Janvier calme', 'trou'], [2, 1, '', 'trou'], [3, 2, 'Menu de midi'], [5, 2, 'Bundle goûter'],
    [7, 2, 'Glaces & boissons'], [9, 2, 'Carte de fidélité'], [11, 2, 'Bons de commande'],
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
          <p class="mq__q petit">J’ai posé 2027 sur vos ventes produit par produit, la progression de chaque magasin et le trafic de 2026. Trois choses à regarder.</p>
          <div class="mq__trois">
            <div class="mq__fait"><span>Trafic</span><span class="att">4 semaines creuses après les Rois</span></div>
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
          <tr><td class="nom">Saint‑Valentin</td><td>7 → 14 févr</td><td class="gris">Pâtisseries à partager</td><td class="num">18</td><td class="gris">+ 8 % de tickets</td><td class="att"><span class="mq__pt att"></span>À produire</td></tr>
          <tr><td class="nom">Carnaval</td><td>6 → 17 mars</td><td class="gris">Beignets, gaufres</td><td class="num">16</td><td class="faible">à fixer</td><td class="faible"><span class="mq__pt off"></span>Posée</td></tr>
        </tbody>
        <tfoot><tr><td colspan="3">Reste de l’année</td><td class="num">19 opérations</td><td colspan="2">le trafic, semaine par semaine</td></tr></tfoot>
      </table>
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
            <p class="mq__q">Combien de temps forts voulez‑vous par mois ?</p>
            <div class="mq__rep">
              <button>Un</button>
              <button class="is-on">Un, deux les gros mois</button>
              <button>Deux</button>
              <button>Je les pose moi‑même</button>
            </div>
            <p class="mq__note">Je propose un par mois, deux en mai, septembre et décembre : ce sont vos trois meilleurs mois en caisse en 2026. Un temps fort, c’est en moyenne 27 pièces à produire.</p>
          </div>
        </div>
      </div>

      <div class="mq__carte">
        <p class="mq__lab">Déjà répondu</p>
        <div class="mq__fait"><span>L’année</span><span>2027</span></div>
        <div class="mq__fait"><span>Les magasins</span><span>Halle, Corbais, Sombreffe, Gosselies</span></div>
        <div class="mq__fait"><span>Les langues</span><span>FR partout, NL à Halle</span></div>
        <div class="mq__fait"><span>Ce qu’on reprend</span><span>Les fêtes, et ce qui a marché en 2026</span></div>
        <div class="mq__fait"><span>Ce qu’on vise</span><span>Le trafic en magasin, semaine par semaine</span></div>
        <div class="mq__fait"><span>Les surfaces d’office</span><span>Facebook, Instagram, écrans, webshop</span></div>
        <p class="mq__note">Une question à la fois. On revient en arrière à tout moment ; rien n’est produit tant que l’année n’est pas validée.</p>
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
      <h3>L’année qui se dessine</h3>
      <div class="mq__l"><span>Temps forts</span><b>15</b></div>
      <div class="mq__l"><span>Promos &amp; offres</span><b>6</b></div>
      <div class="mq__l"><span>Semaines sans rien</span><b class="att">4 — janvier, février</b></div>
      <div class="mq__l"><span>Pièces à produire</span><b>environ 560 sur l’année</b></div>
      <div class="mq__l"><span>Décors IA à payer</span><b>21 — un par opération</b></div>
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
      <div class="mq__etape"><span class="n">1</span><p class="t">L’année</p><p class="d">Le calendrier marketing 2027</p></div>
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
            <td>L’agent du marketing : il décide <b>quoi, quand et combien</b>. Analyse les produits vendus l’an dernier, la progression de chaque magasin et le trafic ; pose l’année et le brief de chaque opération ; tient l’offre (promotions, bundles, bons, fidélité), la newsletter, le site public et les campagnes Meta</td>
            <td class="gris">N’écrit pas les posts, ne dessine pas</td></tr>
          <tr><td class="nom">Community manager</td><td class="gris">MET‑26</td>
            <td>Rédige les posts et crée les designs, suivant le design system : textes FR et NL, visuels, stories, films au trait ; programme, publie et répond aux commentaires et aux avis</td>
            <td class="gris">Ne décide ni le calendrier ni le budget</td></tr>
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
        <div class="mq__l"><span>Calendrier marketing</span><b>2 mois, devient l’année</b></div>
        <div class="mq__l"><span>Régie des écrans</span><b class="gris">reçoit de l’opération</b></div>
        <div class="mq__l"><span>Imprimés et bâches</span><b class="gris">reçoivent de l’opération</b></div>
        <div class="mq__l"><span>Posts du quotidien</span><b class="gris">ligne « Toujours là », un lot par mois</b></div>
        <p class="mq__note">Quatre endroits où l’on pose une date aujourd’hui. Après : <b>un seul, l’année</b> — les autres deviennent des surfaces d’une opération.</p>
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
