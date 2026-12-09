/* Maquette « après » : deux lignes dans l'éditeur d'un service. Posée par capturer.cjs sur le vrai éditeur, dans l'état
   d'arrivée calculé par le module (le premier bloc déjà au planning de la fausse API, le second tiré). On redessine le
   premier bloc comme une ligne à tirer, et on remet les « avant » de l'état de départ (aucun service). */
window.EQ2 = { poser(A, Z, B1, B2) {
  const fo = document.querySelector('.eqp-fo'), tr = fo.querySelector('[data-eqp-trace]'), H0 = +tr.dataset.h0, H1 = +tr.dataset.h1;
  const X = m => ((m - H0) / (H1 - H0) * 100).toFixed(2) + '%', W = (a, b) => ((b - a) / (H1 - H0) * 100).toFixed(2) + '%';
  const hh = m => String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
  const fH = h => String(h).replace('.', ',') + ' h', d1 = (B1[1] - B1[0]) / 60, d2 = (B2[1] - B2[0]) / 60, tot = d1 + d2;
  // Les deux lignes : vertes (le total du jour est dans la fourchette), chacune avec ses deux bords.
  tr.querySelectorAll('.eqp-fo-b.autre').forEach(n => n.remove());
  tr.querySelectorAll('.rouge').forEach(n => n.classList.remove('rouge'));
  const du = tr.querySelector('.eqp-fo-dur'); du.textContent = fH(d2);
  tr.insertAdjacentHTML('beforeend', `<span class="eqp-fo-trait" style="left:${X(B1[0])};width:${W(B1[0], B1[1])}"></span>
    <span class="eqp-fo-poi" style="left:${X(B1[0])}"></span><span class="eqp-fo-poi" style="left:${X(B1[1])}"></span>
    <span class="eqp-fo-bul de" style="left:${X(B1[0])}">${hh(B1[0])}</span><span class="eqp-fo-bul a" style="left:${X(B1[1])}">${hh(B1[1])}</span>
    <span class="eqp-fo-dur" style="left:${X((B1[0] + B1[1]) / 2)}">${fH(d1)}</span>
    <span class="eq2-coup" style="left:${X(B1[1])};width:${W(B1[1], B2[0])}"></span><span class="eq2-coup-t" style="left:${X((B1[1] + B2[0]) / 2)}">coupure ${fH((B2[0] - B1[1]) / 60)}</span>`);
  // La carte « Sur mesure » : les deux blocs, le total, le coût des deux.
  const c = fo.querySelector('.eqp-fo-carte.on'); c.classList.remove('rouge');
  const eur = s => +s.replace(/[^\d,−-]/g, '').replace('−', '-').replace(',', '.'), cout = eur(A.prix) + eur(Z.prix);
  c.querySelector('.t').innerHTML = `Sur mesure · horaire coupé<span>${hh(B1[0])}–${hh(B1[1])} + ${hh(B2[0])}–${hh(B2[1])} · <i>${fH(tot)}</i></span>`;
  c.querySelector('.prix').textContent = '+' + cout.toLocaleString('fr-BE') + ' €';
  c.querySelectorAll('.d .ko').forEach(n => n.remove());
  // Les effets : de l'état de départ (aucun service) à l'état d'arrivée (les deux blocs).
  const E = fo.querySelectorAll('.eqp-fo-effs > div'), av = h => h.split('→')[0], ap = h => h.split('→')[1];
  [1, 2, 3].forEach(i => { const b2 = E[i].querySelector('b'); if (b2 && A.effs[i].b.includes('→') && Z.effs[i].b.includes('→')) { b2.innerHTML = av(A.effs[i].b) + '→' + ap(Z.effs[i].b); } });
  E[1].querySelector('em').textContent = E[1].querySelector('em').textContent.replace(/^[+−][^·]*/, '+' + cout.toLocaleString('fr-BE') + ' € ');
  E[2].querySelector('em').textContent = '+' + fH(tot) + ' au planning';
  // La règle, le pied, les boutons.
  const D = fo.querySelector('.eqp-fo-regle'); D.innerHTML = D.innerHTML.replace('tirez un bord pour ajuster.', 'tirez un bord pour ajuster. Une deuxième ligne dans un espace libre : horaire coupé.');
  const res = fo.querySelector('.eqp-fo-res'); res.querySelectorAll('.tag-r').forEach(n => n.remove());
  res.innerHTML = res.innerHTML.replace(/\d\d:\d\d–\d\d:\d\d[\s\S]*$/, `${hh(B1[0])}–${hh(B1[1])} + ${hh(B2[0])}–${hh(B2[1])} · ${fH(tot)} · +${cout.toLocaleString('fr-BE')} €`);
  const ok = fo.querySelector('[data-eqp-ok]'); ok.textContent = 'Ajouter les 2 blocs'; ok.disabled = false;
  const sv = fo.querySelector('[data-eqp-ok-suivant]'); if (sv) { sv.textContent = sv.textContent.replace(/^Ajouter et suivant/, 'Ajouter et suivant'); sv.disabled = false; }
  fo.querySelector('.eqp-fo-nav').innerHTML = A.nav;   // avant d'enregistrer, Emma est encore au repos
  fo.querySelectorAll('.eqp-fo-err').forEach(n => n.remove());
  tr.insertAdjacentHTML('beforeend', `<button type="button" class="eq2-x" style="left:${X((B1[0] + B1[1]) / 2)}">retirer</button><button type="button" class="eq2-x" style="left:${X((B2[0] + B2[1]) / 2)}">retirer</button>`);
} };
