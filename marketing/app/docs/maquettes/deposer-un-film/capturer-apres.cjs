const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = __dirname; const IMG = path.join(OUT, 'img');
const b64 = (f) => 'data:image/jpeg;base64,' + fs.readFileSync(path.join(IMG, f)).toString('base64');

// Les vraies images du film de campagne (15 s) de la médiathèque, tirées par ffmpeg.
const FR = { frise: b64('frise.jpg'), a: b64('t1.5.jpg'), b: b64('t4.0.jpg'), c: b64('t7.5.jpg'), d: b64('t11.0.jpg') };
const ETAPES = ['Le film', 'Les morceaux', 'Les étiquettes', 'L’envoi'];

// Réécrit l'assistant réel : même coquille, mêmes classes, le contenu de « Déposer un film ».
const POSER = (n, FR, ETAPES) => {
  const box = document.querySelector('.imp__box');
  box.closest('.imp').setAttribute('aria-label', 'Déposer un film');
  box.querySelector('.imp__kicker').textContent = 'Déposer un film';
  const ol = box.querySelector('.imp__steps'); ol.innerHTML = '';
  ETAPES.forEach((t, i) => {
    const li = document.createElement('li');
    li.className = n === i + 1 ? 'is-on' : n > i + 1 ? 'is-done' : '';
    li.innerHTML = '<span>' + (i + 1) + '</span>'; li.append(t); ol.append(li);
  });

  const tete = box.querySelector('.imp__head');
  [...tete.querySelectorAll('.btn')].forEach((e) => e.remove());
  const btn = (t, p) => { const x = document.createElement('button'); x.type = 'button';
    x.className = 'btn' + (p ? ' btn--primary' : ''); x.textContent = t; tete.append(x); };
  btn('Annuler');
  if (n === 1) { btn('Morceaux →', true); }
  if (n === 2) { btn('← Le film'); btn('Étiquettes →', true); }
  if (n === 3) { btn('← Les morceaux'); btn('Couper et envoyer les 4 morceaux', true); }
  if (n === 4) { btn('Voir dans la médiathèque', true); }

  const corps = box.querySelector('.imp__body') || box.querySelector('.imp__drop').parentElement;
  corps.className = 'imp__body'; corps.innerHTML = '';
  const h = (s) => { const d = document.createElement('div'); d.innerHTML = s; return d.firstElementChild; };

  if (n === 1) {
    corps.append(h(`<div class="imp__drop"><strong>Glissez le film ici</strong>
      <span>ou cliquez pour le choisir — MP4, MOV, WebM ; un seul à la fois</span></div>`));
    corps.append(h(`<div class="mf-depot"><div class="mf-depot__v"><img src="${FR.a}" alt=""></div>
      <div><div class="mf-depot__n">lunch-bureau-campagne.mp4</div>
      <div class="mf-no">1080 × 1350 · 15,0 s · 18,4 Mo · MP4</div>
      <p class="mf-depot__w">Le film entier reste ici, dans la médiathèque du Marketing. Ce sont ses morceaux
      qui partent chez TF Buddy : il n'accepte pas plus de 40 Mo par fichier.</p></div></div>`));
  }

  if (n === 2) {
    corps.append(h(`<span class="imp__label">Le film, seconde par seconde</span>`));
    corps.append(h(`<div class="mf-ligne"><img class="mf-frise" src="${FR.frise}" alt="Le film, une image par seconde">
      <div class="mf-seg" style="left:6.7%;width:20%"><b>1</b></div>
      <div class="mf-seg" style="left:30%;width:20%"><b>2</b></div>
      <div class="mf-seg" style="left:53.3%;width:16.7%"><b>3</b></div>
      <div class="mf-seg" style="left:73.3%;width:20%"><b>4</b></div>
      <div class="mf-ech"><span>0 s</span><span>5 s</span><span>10 s</span><span>15 s</span></div></div>`));
    const t = h(`<table class="imp__table"><thead><tr><th></th><th>Ce qu'on voit</th><th>Ici ça commence</th>
      <th>Ici ça finit</th><th>Durée</th><th></th></tr></thead><tbody></tbody></table>`);
    [['1,0', '4,0', '3,0', 'a', 'Les mains qui dressent'], ['4,5', '7,5', '3,0', 'b', 'Le plateau qui tourne'],
     ['8,0', '10,5', '2,5', 'c', 'La vitrine de midi'], ['11,0', '14,0', '3,0', 'd', 'La salle qui se remplit']]
      .forEach(([de, a, duree, img, quoi]) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td><div class="mf-mini"><img src="${FR[img]}" alt=""></div></td>
          <td class="imp__row-name">${quoi}</td><td><input value="${de} s" size="5"></td>
          <td><input value="${a} s" size="5"></td><td>${duree} s</td>
          <td><button type="button" class="btn btn--sm">Retirer</button></td>`;
        t.querySelector('tbody').append(tr);
      });
    corps.append(t);
    corps.append(h(`<div class="mf-r"><button type="button" class="btn btn--sm">+ Un morceau de plus</button>
      <span class="mf-no">Un morceau dure 20 s au plus. C'est la régie qui coupe, comme pour les films des écrans.</span></div>`));
  }

  if (n === 3) {
    corps.append(h(`<div class="imp__batch"><span class="imp__label">Pour les 4 morceaux</span>
      <div class="mf-r"><span class="mf-r__n">Usage</span>
        <span class="tagr tagr--usage"><span class="tagr__text">Écrans</span></span>
        <span class="tagr tagr--usage"><span class="tagr__text">Réseaux</span></span>
        <span class="tagr tagr--usage mf-off"><span class="tagr__text">Catalogue</span></span>
        <span class="tagr tagr--usage mf-off"><span class="tagr__text">Webshop</span></span></div>
      <div class="mf-r"><span class="mf-r__n">Mouvement</span>
        <span class="tagr tagr--mouvement"><span class="tagr__text">Morceau</span></span>
        <span class="mf-no">Ce qui sort d'un film déposé est un morceau. Il garde le film d'où il vient.</span></div>
      <div class="mf-r">
        <label><span class="mf-r__n">Moment</span><select><option>Midi</option></select></label>
        <label><span class="mf-r__n">Saison</span><select><option>—</option></select></label>
        <label><span class="mf-r__n">Catégorie</span><select><option>Sandwichs &amp; salés</option></select></label>
        <label><span class="mf-r__n">Boutique</span><select><option>Réseau</option></select></label>
        <label><span class="mf-r__n">Étiquettes libres</span><input value="lunch, bureau" size="16"></label>
      </div></div>`));
    corps.append(h(`<span class="imp__label">Chaque morceau</span>`));
    const g = h('<div class="mf-g"></div>');
    [['a', 'les mains qui dressent', '3,0 s', ''], ['b', 'le plateau qui tourne', '3,0 s', 'Plateau sandwiches'],
     ['c', 'la vitrine de midi', '2,5 s', 'Viennoiseries'], ['d', 'la salle qui se remplit', '3,0 s', '']]
      .forEach(([img, nom, duree, prod]) => {
        g.append(h(`<div class="mf-c"><div class="mf-c__v"><img src="${FR[img]}" alt="">
          <span class="media__badge">▶ ${duree}</span></div>
          <input class="mf-c__n" value="Lunch au bureau — ${nom}">
          <div class="mf-c__t">${prod
            ? '<span class="tagr tagr--produit"><span class="tagr__text">' + prod + '</span></span>'
            : '<span class="tagr tagr--produit mf-off"><span class="tagr__text">+ produit</span></span>'}</div>
          <p class="mf-c__w">${prod
            ? 'Il montre un produit : bon pour un post, refusé comme décor d\'un mini-film.'
            : 'Un décor : il peut servir de fond à un mini-film.'}</p></div>`));
      });
    corps.append(g);
  }

  if (n === 4) {
    corps.append(h(`<div class="imp__progress"><div class="imp__bar" style="width:100%"></div></div>`));
    corps.append(h(`<p class="mf-no mf-bilan">4 morceaux coupés par la régie, rangés dans la médiathèque du Marketing,
      puis envoyés dans celle de TF Buddy avec leur image et leurs étiquettes.</p>`));
    const r = h('<div class="mf-res"></div>');
    [['a', 'les mains qui dressent', 'Rangé ici · envoyé chez TF Buddy (n° 41)'],
     ['b', 'le plateau qui tourne', 'Rangé ici · envoyé chez TF Buddy (n° 42)'],
     ['c', 'la vitrine de midi', 'Rangé ici · envoyé chez TF Buddy (n° 43)'],
     ['d', 'la salle qui se remplit', 'Rangé ici · envoyé chez TF Buddy (n° 44)']]
      .forEach(([img, nom, etat]) => {
        r.append(h(`<div class="mf-res__l"><div class="mf-mini"><img src="${FR[img]}" alt=""></div>
          <span class="mf-res__n">Lunch au bureau — ${nom}</span><span class="mf-res__e">${etat}</span></div>`));
      });
    corps.append(r);
    corps.append(h(`<p class="mf-no">Le film entier reste dans la médiathèque du Marketing : on le garde pour
      en retailler d'autres morceaux plus tard. Rien n'est publié — les morceaux sont rangés, c'est tout.</p>`));
  }
};

const CSS = `
.mf-ligne{position:relative;margin:10px 0 22px}
.mf-frise{width:100%;display:block;border-radius:10px}
.mf-seg{position:absolute;top:-3px;bottom:20px;border:2px solid #8D1D2C;border-radius:10px;background:rgba(141,29,44,.14)}
.mf-seg b{position:absolute;top:-12px;left:-12px;width:24px;height:24px;border-radius:12px;background:#8D1D2C;color:#fff;
  font-size:12px;line-height:24px;text-align:center;font-weight:700}
.mf-ech{display:flex;justify-content:space-between;font-size:12px;color:#7a736a;margin-top:4px}
.imp__table input{font:inherit;font-size:13.5px;padding:4px 7px;border:1px solid #ddd6cb;border-radius:7px;background:#fff}
.mf-mini{width:58px;height:58px;border-radius:8px;overflow:hidden;background:#f5efe4}
.mf-mini img{width:100%;height:100%;object-fit:cover;display:block}
.mf-r{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:9px 0}
.mf-r label{display:flex;align-items:center;gap:6px}
.mf-r__n{font-size:12.5px;color:#7a736a;white-space:nowrap}
.mf-r select,.mf-r input{font:inherit;font-size:13.5px;padding:5px 8px;border:1px solid #ddd6cb;border-radius:8px;background:#fff}
.mf-no{font-size:12.5px;color:#7a736a;line-height:1.45}
.mf-off{opacity:.42}
.mf-g{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-top:10px}
.mf-c{border:1px solid #e7e0d5;border-radius:12px;padding:10px;background:#fff}
.mf-c__v{position:relative;border-radius:8px;overflow:hidden;aspect-ratio:4/5;background:#f5efe4}
.mf-c__v img{width:100%;height:100%;object-fit:cover;display:block}
.mf-c__v .media__badge{position:absolute;left:8px;bottom:8px;margin:0}
.mf-c__n{display:block;width:100%;box-sizing:border-box;font:inherit;font-size:13px;margin-top:9px;
  padding:5px 7px;border:1px solid #ddd6cb;border-radius:8px}
.mf-c__t{margin-top:7px}
.mf-c__w{font-size:12px;color:#7a736a;margin:7px 0 0;line-height:1.35}
.mf-depot{display:flex;gap:14px;align-items:flex-start;margin-top:14px;border:1px solid #e7e0d5;border-radius:12px;padding:12px;background:#fff}
.mf-depot__v{width:96px;aspect-ratio:4/5;border-radius:8px;overflow:hidden;flex:none;background:#f5efe4}
.mf-depot__v img{width:100%;height:100%;object-fit:cover;display:block}
.mf-depot__n{font-weight:600;font-size:14.5px}
.mf-depot__w{font-size:12.5px;color:#7a736a;margin:8px 0 0;max-width:62ch;line-height:1.45}
.mf-bilan{margin:10px 0 14px}
.mf-res__l{display:flex;align-items:center;gap:12px;padding:8px 0;border-top:1px solid #efe9de}
.mf-res__n{font-size:13.5px}
.mf-res__e{margin-left:auto;font-size:12.5px;color:#2E6E4E}`;

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2000);
  await p.getByRole('button', { name: 'Importer des photos' }).click();
  await p.waitForTimeout(800);
  await p.addStyleTag({ content: CSS });
  const noms = ['4-apres-1-le-film.png', '5-apres-2-les-morceaux.png', '6-apres-3-les-etiquettes.png', '7-apres-4-l-envoi.png'];
  for (let n = 1; n <= 4; n++) {
    await p.evaluate(([n, FR, ETAPES, src]) => new Function('return ' + src)()(n, FR, ETAPES), [n, FR, ETAPES, POSER.toString()]);
    await p.waitForTimeout(450);
    await p.locator('.imp__box').first().screenshot({ path: path.join(OUT, noms[n - 1]) });
  }
  console.log('ok');
  await b.close();
})();
