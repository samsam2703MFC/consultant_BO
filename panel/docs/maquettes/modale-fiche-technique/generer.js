/* Maquette : la modale produit du dashboard magasin, 4e onglet « Fiche technique » (demande du 12/12/2026),
 * la fiche de l'application cuisine (TF Buddy : GET /products/{id}/technical-sheet/raw et
 * GET /subrecipes/{id}/technical-sheet/raw), en lecture seule. Données FICTIVES dans donnees.json.
 *   node panel/docs/maquettes/modale-fiche-technique/generer.js   →  a.html (le produit), a-sous.html (la sous-recette) */
const fs = require('fs'), path = require('path');
const D = JSON.parse(fs.readFileSync(path.join(__dirname, 'donnees.json'), 'utf8'));
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const nf = (n, d) => (+n).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/ /g, ' ');
const fE = n => nf(n, 2) + ' €';
const qte = (q, u) => (Number.isInteger(q) ? nf(q, 0) : nf(q, 1)) + ' ' + u;

const faits = F => `<div class="ft-faits ${F.length % 3 === 0 ? "c3" : "c2"}">${F.map(([k, v, s]) => `<div class="ft-fait"><span class="k">${esc(k)}</span><b>${esc(v)}</b>${s ? `<small>${esc(s)}</small>` : ''}</div>`).join('')}</div>`;
const allerg = A => `<div class="ft-all"><span class="k">Allergènes</span><b>${A.map(esc).join(' · ')}</b><span class="fi-note">Vérifier les ingrédients avant de servir une personne allergique.</span></div>`;
const photo = (lib, sous) => `<figure class="ft-photo"><div class="img" role="img" aria-label="${esc(lib)}"><svg viewBox="0 0 120 80" aria-hidden="true"><ellipse cx="60" cy="52" rx="46" ry="14" fill="#e9dccb"/><path d="M18 48 Q60 8 102 48 Q60 40 18 48Z" fill="#d7b98f"/><path d="M24 47 Q60 30 96 47" stroke="#9fbf7a" stroke-width="5" fill="none"/><path d="M28 47 Q60 36 92 47" stroke="#d9705a" stroke-width="3" fill="none"/></svg></div><figcaption>${esc(lib)}${sous ? `<small>${esc(sous)}</small>` : ''}</figcaption></figure>`;

const tableRecette = (L, pied) => `<table class="ft-rt"><tbody>${L.map(([n, q, u, s]) => `<tr><td>${esc(n)}${s ? `<small>${esc(s)}</small>` : ''}</td><td class="q">${qte(q, u)}</td></tr>`).join('')}</tbody>${pied ? `<tfoot><tr><td>${esc(pied[0])}</td><td class="q">${esc(pied[1])}</td></tr></tfoot>` : ''}</table>`;
const etapes = E => `<ol class="ft-et">${E.map((e, i) => `<li><b>${i + 1}</b><span>${esc(e)}</span></li>`).join('')}</ol>`;

const carte = (p, i) => {
  const sub = p.type === 'sub';
  const total = p.recette.filter(l => l[2] === 'g').reduce((a, l) => a + l[1], 0);
  return `<section class="ft-carte">
    <div class="ft-ch"><span class="n">${i + 1}</span><div class="t"><span class="k">${sub ? 'Sous-recette' : 'Recette du produit'}</span><h3>${esc(p.nom)}</h3></div>
      <span class="fi-note">${sub ? `lot de base ${esc(p.lot)} · <b>${esc(p.pour1)}</b> à produire pour 1 pièce` : 'pour 1 pièce'} · ${esc(p.temps)}</span></div>
    <div class="ft-cdeux">
      <div><div class="ft-sh">Recette</div>${tableRecette(p.recette, sub ? ['Pour 1 pièce', qte(total, 'g')] : null)}</div>
      <div><div class="ft-sh">Mise en œuvre</div>${etapes(p.etapes)}</div>
    </div>
    ${sub ? `<a class="ft-lien" href="a-sous.html">Fiche technique de la sous-recette ›</a>` : ''}
  </section>`;
};

const pied = (C, E) => `<div class="ft-pied">
  <div><div class="ft-sh">Compétences requises</div><p>${C.map(esc).join(' · ')}</p></div>
  ${E ? `<div><div class="ft-sh">Emballage, pour 1 pièce</div><p>${E.map(([n, q]) => `${esc(n)} × ${esc(q)}`).join(' · ')}</p></div>` : ''}
</div>`;

const P = D.produit;
const entete = (onglet) => `
  <div class="fi-hd"><div class="t"><h2>${esc(P.nom)}</h2><div class="s">${esc(P.cat)} · ${esc(P.groupe)} · ${esc(D.magasin)} · ${esc(D.jourTxt)}</div><div class="fi-chips">
    <span class="fi-chip">aujourd’hui <b>${D.jour.q} vendus</b> · ${fE(D.jour.ca)}</span><span class="fi-chip">prix encaissé <b>${fE(P.prix)}</b></span><span class="fi-chip">prix réseau <b>${fE(P.reseau)}</b></span></div></div><button type="button" class="fi-x" aria-label="fermer">✕</button></div>
  <div class="fi-ong"><button type="button">Ventes · 12 semaines</button><button type="button">Prix face au réseau <small>volume × prix</small></button><button type="button">Recette & marge <small>coût, marge, coefficient</small></button><button type="button" class="on">Fiche technique <small>préparation, conservation</small></button></div>`;

const source = `<span class="fi-note">la fiche de l’application cuisine, lue chez TF Buddy · lecture seule : elle se modifie dans le panel</span>`;

const corpsProduit = `
    <div class="fi-barre"><div class="ft-qte"><span>Quantités pour</span><button type="button" aria-label="moins">−</button><b>1 pièce</b><button type="button" aria-label="plus">+</button></div>${source}</div>
    <div class="ft-haut">${photo('Photo du produit', 'vitrine, face avant')}<div class="ft-droite">${faits(D.faits)}${allerg(D.allergenes)}</div></div>
    <div class="ft-titre"><h3>Quantités et mise en œuvre</h3><span class="fi-note">${D.preparations.length} préparations, dans l’ordre du travail</span></div>
    ${D.preparations.map(carte).join('')}
    ${pied(D.competences, D.emballage)}`;

const S = D.sous;
const corpsSous = `
    <div class="fi-barre"><a class="ft-retour" href="a.html">‹ ${esc(P.nom)}</a>${source}</div>
    <div class="ft-titre ft-tsous"><span class="k">Sous-recette</span><h3>${esc(S.nom)}</h3><span class="fi-note">utilisée par ${esc(P.nom)} : préparation 1</span></div>
    <div class="ft-haut">${photo('Photo de la sous-recette', 'bac filmé au contact')}<div class="ft-droite">${faits(S.faits)}${allerg(S.allergenes)}</div></div>
    <section class="ft-carte">
      <div class="ft-ch"><span class="n">1</span><div class="t"><span class="k">Lot de base</span><h3>${esc(S.rendement)} · ${esc(S.pieces)}</h3></div><span class="fi-note">${esc(D.preparations[0].temps)}</span></div>
      <div class="ft-cdeux">
        <div><div class="ft-sh">Recette</div>${tableRecette(S.recette, ['Rendement', S.rendement])}</div>
        <div><div class="ft-sh">Mise en œuvre</div>${etapes(D.preparations[0].etapes)}</div>
      </div>
    </section>
    ${pied(S.competences, null)}`;

const page = (titre, corps) => `<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Maquette — modale produit, ${esc(titre)}</title>
<link rel="stylesheet" href="../../../../shared/public/assets/ds/global.css"><link rel="stylesheet" href="../../../public/dashboard/dashboard.css"><link rel="stylesheet" href="ft.css">
</head><body class="ft-body">
<div class="ft-fond-t">Dashboard magasin · ${esc(D.magasin)} · vue Jour — la modale s’ouvre d’un clic sur un produit · données FICTIVES</div>
<div id="db-fiche"><div class="fi-voile"></div><div class="fi-modale" role="dialog" aria-modal="true" aria-label="${esc(P.nom)}">
  ${entete()}
  <div class="fi-bd">${corps}
  </div></div></div>
<script>document.fonts.ready.then(function(){var o=document.querySelector('.fi-ong');o.scrollLeft=o.scrollWidth;});</script>
</body></html>`;

fs.writeFileSync(path.join(__dirname, 'a.html'), page('fiche technique', corpsProduit));
fs.writeFileSync(path.join(__dirname, 'a-sous.html'), page('fiche de la sous-recette', corpsSous));
console.log('a.html et a-sous.html écrits');
