// Le balisage des trois écrans « après », dans les styles du module (variables du design system).
// Rectangles aux coins arrondis, pas de pastilles, pas de bande de couleur sur un bord, peu de texte.
const CSS = `
.mq{font:inherit;color:var(--ink)}
.mq h2{margin:0 0 2px;font-size:19px;letter-spacing:-.01em;text-transform:none;color:var(--ink)}
.mq__sous{margin:0 0 18px;color:var(--muted);font-size:13px}
.mq__carte{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px 20px;margin-bottom:14px}
.mq__lab{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);margin:0 0 10px}
.mq__rangee{display:flex;gap:10px;flex-wrap:wrap}
.mq__opt{border:1px solid var(--line);border-radius:10px;background:#fff;padding:9px 14px;font-size:14px;color:var(--ink)}
.mq__opt.is-on{border-color:var(--accent);color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq__trois{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
.mq__voie{border:1px solid var(--line);border-radius:14px;background:#fff;padding:18px;display:flex;flex-direction:column;min-height:186px}
.mq__voie.is-on{border-color:var(--accent);box-shadow:inset 0 0 0 1px var(--accent)}
.mq .mq__voie h3{margin:0 0 6px;font-size:15.5px;line-height:1.3;text-transform:none;letter-spacing:-.005em;color:var(--ink);font-weight:600}
.mq__voie p{margin:0;color:var(--muted-2);font-size:13px;line-height:1.5}
.mq__pied{margin-top:auto;padding-top:14px;color:var(--faint);font-size:12px}
.mq__pied.is-reco{color:var(--accent)}
.mq__num{width:22px;height:22px;border-radius:7px;border:1px solid var(--line);display:inline-flex;align-items:center;justify-content:center;font-size:12px;color:var(--faint);margin-bottom:12px}
.mq__voie.is-on .mq__num{border-color:var(--accent);color:var(--accent)}
.mq table{width:100%;border-collapse:collapse;font-size:13.5px}
.mq thead th{text-align:left;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);font-weight:600;padding:0 10px 8px;background:var(--table-head)}
.mq thead th.num,.mq td.num{text-align:right}
.mq tbody td{padding:10px;border-top:1px solid var(--row-line);vertical-align:top}
.mq tbody tr.is-on td{background:#FCF6F7}
.mq .nom{font-weight:600}
.mq .ok{color:var(--green)}
.mq .no{color:var(--danger)}
.mq .gris{color:var(--muted)}
.mq__note{margin:10px 0 0;font-size:12.5px;color:var(--muted);line-height:1.55}
.mq__point{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--green);margin-right:7px;vertical-align:1px}
.mq__point.no{background:var(--danger)}
.mq__agent{display:flex;gap:14px;align-items:flex-start}
.mq__port{width:54px;height:54px;border-radius:12px;background:var(--chip);flex:0 0 auto;overflow:hidden}
.mq__port img{width:100%;height:100%;object-fit:cover}
.mq__qui{font-size:12px;color:var(--faint);margin:0 0 2px}
.mq__q{margin:0 0 14px;font-size:17px;line-height:1.35}
.mq__fait{display:flex;gap:10px;align-items:baseline;padding:8px 0;border-top:1px solid var(--row-line);font-size:13.5px}
.mq__fait span:first-child{color:var(--muted);min-width:148px}
.mq__rep{display:flex;gap:9px;flex-wrap:wrap;margin-top:2px}
.mq__rep button{border:1px solid var(--line);border-radius:10px;background:#fff;padding:10px 15px;font:inherit;font-size:14px;color:var(--ink)}
.mq__rep button.is-on{border-color:var(--accent);color:var(--accent)}
.mq__fiche{background:var(--total-line);border:1px solid var(--line);border-radius:14px;padding:16px 18px}
.mq .mq__fiche h3{margin:0 0 12px;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--faint);font-weight:600}
.mq__l{display:flex;justify-content:space-between;gap:12px;padding:7px 0;font-size:13.5px;border-top:1px solid var(--row-line)}
.mq__l:first-of-type{border-top:0}
.mq__l b{font-weight:600}
`

const ECRANS = {
  // ── 3 · l'entrée : trois façons de partir
  options: `
  <div class="mq">
    <h2>Par quoi commencez‑vous ?</h2>
    <p class="mq__sous">Trois chemins, le même assistant ensuite — tout reste modifiable jusqu’à l’envoi.</p>

    <div class="mq__carte">
      <p class="mq__lab">Pour qui</p>
      <div class="mq__rangee">
        <button class="mq__opt">Un magasin</button>
        <button class="mq__opt is-on">Plusieurs magasins</button>
        <button class="mq__opt">La marque (compte réseau)</button>
      </div>
      <p class="mq__note">La marque parle au nom du réseau, sur son compte publicitaire ; un magasin parle depuis sa Page, avec sa zone et sa langue.</p>
    </div>

    <div class="mq__trois">
      <div class="mq__voie">
        <span class="mq__num">1</span>
        <h3>Reprendre une campagne</h3>
        <p>Une des vôtres, ou une de l’agence. L’assistant se remplit ; vous changez ce que vous voulez.</p>
        <div class="mq__pied">10 campagnes disponibles</div>
      </div>
      <div class="mq__voie">
        <span class="mq__num">2</span>
        <h3>Copier telle quelle chez Meta</h3>
        <p>La campagne entière recopiée, en pause. Fidèle au détail près, mais hors des contrôles du module.</p>
        <div class="mq__pied">copie fidèle · un clic</div>
      </div>
      <div class="mq__voie is-on">
        <span class="mq__num">3</span>
        <h3>Partir d’une idée, avec le Community manager</h3>
        <p>Il pose quelques questions, puis propose tout : objectif, public, budget par magasin, textes FR et NL.</p>
        <div class="mq__pied is-reco">conseillé si vous partez de zéro</div>
      </div>
    </div>

    <p class="mq__note"><span class="mq__point no"></span>Compte publicitaire impayé chez Meta : une campagne se crée, mais rien ne diffuse tant que ce n’est pas réglé.</p>
  </div>`,

  // ── 4 · reprendre : les campagnes de l'agence deviennent disponibles
  reprendre: `
  <div class="mq">
    <h2>Reprendre une campagne</h2>
    <p class="mq__sous">Les vôtres et celles de l’agence. Dépenses lues chez Meta, 1<sup>er</sup> sept. → 31 déc. 2026.</p>

    <div class="mq__carte" style="padding:18px 8px 8px">
      <table>
        <thead><tr><th style="padding-left:12px">Campagne</th><th>Objectif</th><th class="num">Dépensé</th><th>Ce qui se reprend</th></tr></thead>
        <tbody>
          <tr class="is-on"><td style="padding-left:12px"><span class="nom">PROMO_WEBSHOP</span><br><span class="gris">de l’agence · compte réseau</span></td>
            <td>Ventes</td><td class="num">451,14 PLN</td>
            <td><span class="ok">objectif, budget, dates, zone, âge, genre, centres d’intérêt, langues, textes</span><br><span class="no">publics enregistrés de l’agence : à refaire</span></td></tr>
          <tr><td style="padding-left:12px"><span class="nom">PROMO_TARTES</span><br><span class="gris">de l’agence · compte réseau</span></td>
            <td>Trafic</td><td class="num">815,10 PLN</td><td><span class="ok">objectif, budget, dates, zone, visuel</span></td></tr>
          <tr><td style="padding-left:12px"><span class="nom">PROMO_COUGNOUS</span><br><span class="gris">de l’agence · compte réseau</span></td>
            <td>Trafic</td><td class="num">630,42 PLN</td><td><span class="ok">objectif, budget, dates, zone, visuel</span></td></tr>
          <tr><td style="padding-left:12px"><span class="nom">PROMO_MENU_LUNCH</span><br><span class="gris">de l’agence · compte réseau</span></td>
            <td>Trafic</td><td class="num">450,39 PLN</td><td><span class="ok">objectif, budget, dates, zone, visuel</span></td></tr>
          <tr><td style="padding-left:12px"><span class="nom">NOTORIETE_GENERAL</span><br><span class="gris">de l’agence · compte réseau</span></td>
            <td>Notoriété</td><td class="num">2 493,61 PLN</td><td><span class="ok">objectif, budget, dates, zone</span><br><span class="no">visuel : dark post, à refaire</span></td></tr>
        </tbody>
      </table>
    </div>

    <div class="mq__carte">
      <p class="mq__lab">Ce que l’assistant reprend de PROMO_WEBSHOP</p>
      <div class="mq__l"><span>Objectif</span><b>Ventes · bouton Commander</b></div>
      <div class="mq__l"><span>Destination</span><b>Webshop de chaque magasin, avec ses UTM</b></div>
      <div class="mq__l"><span>Budget</span><b>451,14 PLN sur 4 mois → proposé 4 PLN / jour / magasin</b></div>
      <div class="mq__l"><span>Zone</span><b>8 km autour de chaque magasin</b></div>
      <div class="mq__l"><span>Public détaillé</span><b>25–54 ans, femmes, boulangerie et pâtisserie</b></div>
      <div class="mq__l"><span>Publics enregistrés</span><b class="no">ceux du compte de l’agence — à refaire à l’étape 3</b></div>
      <p class="mq__note">Rien n’est deviné : ce que Meta ne rend pas est écrit en rouge et vous est redemandé, jamais rempli au hasard.</p>
    </div>
  </div>`,

  // ── 5 · le Community manager, une question à la fois
  agent: `
  <div class="mq" style="display:grid;grid-template-columns:1.25fr .95fr;gap:18px;align-items:start">
    <div>
      <div class="mq__carte">
        <div class="mq__agent">
          <span class="mq__port"><img src="__PORTRAIT__" alt=""></span>
          <div style="flex:1">
            <p class="mq__qui">Community manager · MET‑26</p>
            <p class="mq__q">Combien voulez‑vous y mettre ?</p>
            <div class="mq__rep">
              <button>150 PLN</button>
              <button class="is-on">300 PLN</button>
              <button>500 PLN</button>
              <button>Je dis un montant</button>
            </div>
            <p class="mq__note">Je propose 300 PLN : PROMO_COUGNOUS, votre dernière promo produit, a dépensé 630 PLN sur toute sa durée. Je répartis au prorata des ventes de chaque caisse sur 28 jours.</p>
          </div>
        </div>
      </div>

      <div class="mq__carte">
        <p class="mq__lab">Déjà répondu</p>
        <div class="mq__fait"><span>Pour qui</span><span>Les 4 magasins</span></div>
        <div class="mq__fait"><span>Quoi</span><span>La galette des rois</span></div>
        <div class="mq__fait"><span>Quand</span><span>du 2 au 12 janvier</span></div>
        <div class="mq__fait"><span>Où l’on envoie</span><span>Le webshop de chaque magasin</span></div>
        <p class="mq__note">Une question à la fois. On revient en arrière à tout moment ; rien ne part sans votre accord à l’étape 6.</p>
      </div>
    </div>

    <div class="mq__fiche">
      <h3>La campagne qui se dessine</h3>
      <div class="mq__l"><span>Objectif</span><b>Ventes</b></div>
      <div class="mq__l"><span>Compte</span><b>Réseau · PLN</b></div>
      <div class="mq__l"><span>Magasins</span><b>Halle, Corbais, Sombreffe, Gosselies</b></div>
      <div class="mq__l"><span>Zone</span><b>8 km autour de chacun</b></div>
      <div class="mq__l"><span>Dates</span><b>2 → 12 janvier</b></div>
      <div class="mq__l"><span>Budget</span><b>300 PLN · 27 PLN / jour</b></div>
      <div class="mq__l"><span>Textes</span><b class="gris">FR et NL — il les écrit ensuite</b></div>
      <div class="mq__l"><span>Visuel</span><b class="gris">proposé à l’étape suivante</b></div>
      <p class="mq__note">Quand tout est répondu, il passe les contrôles de l’étape 6 puis <b>crée la campagne en pause</b> chez Meta. Elle existe, elle ne diffuse pas : c’est vous qui la réveillez.</p>
    </div>
  </div>`,

  // ── 6 · ce que l'agent a créé : une campagne en pause, à réveiller
  creee: `
  <div class="mq">
    <h2>C’est créé, en pause</h2>
    <p class="mq__sous">La campagne existe chez Meta. Rien ne diffuse tant que vous ne la réveillez pas.</p>

    <div class="mq__carte">
      <div class="mq__agent">
        <span class="mq__port"><img src="__PORTRAIT__" alt=""></span>
        <div style="flex:1">
          <p class="mq__qui">Community manager · MET‑26</p>
          <p class="mq__q" style="font-size:15.5px">J’ai créé « Galette des rois · janv. 2027 » sur le compte réseau : 1 campagne, 4 ensembles — un par magasin — et 4 publicités. Tout est en pause.</p>
          <div class="mq__rep">
            <button class="is-on">Réveiller maintenant</button>
            <button>Réveiller le 2 janvier</button>
            <button>Voir chez Meta</button>
            <button>Modifier avant</button>
          </div>
        </div>
      </div>
    </div>

    <div class="mq__carte" style="padding:18px 8px 8px">
      <table>
        <thead><tr><th style="padding-left:12px">Ce qui a été créé</th><th>Magasin</th><th class="num">Budget / jour</th><th>État</th></tr></thead>
        <tbody>
          <tr><td style="padding-left:12px"><span class="nom">Galette des rois · janv. 2027</span><br><span class="gris">campagne · objectif Ventes</span></td>
            <td class="gris">les 4</td><td class="num">27 PLN</td><td><span class="mq__point no"></span>En pause</td></tr>
          <tr><td style="padding-left:12px">Ensemble · Halle</td><td>Halle</td><td class="num">9 PLN</td><td><span class="mq__point no"></span>En pause</td></tr>
          <tr><td style="padding-left:12px">Ensemble · Corbais</td><td>Corbais</td><td class="num">7 PLN</td><td><span class="mq__point no"></span>En pause</td></tr>
          <tr><td style="padding-left:12px">Ensemble · Sombreffe</td><td>Sombreffe</td><td class="num">6 PLN</td><td><span class="mq__point no"></span>En pause</td></tr>
          <tr><td style="padding-left:12px">Ensemble · Gosselies</td><td>Gosselies</td><td class="num">5 PLN</td><td><span class="mq__point no"></span>En pause</td></tr>
        </tbody>
      </table>
      <p class="mq__note">Budgets répartis au prorata des ventes de chaque caisse sur 28 jours, comme le fait déjà l’assistant.</p>
    </div>

    <p class="mq__note"><span class="mq__point no"></span>Compte publicitaire impayé chez Meta : même réveillée, elle ne diffusera pas tant que ce n’est pas réglé.</p>
  </div>`,
}

module.exports = { CSS, ECRANS }
