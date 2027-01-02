/* La page d'appel : le concept seulement. Aucun montant, aucun taux, ni ici ni dans ce que le serveur envoie (Sam, 02/01/2027) :
   le détail se lit après la connexion. */
(async function () {
  const { $, $$, es, api } = INVEST;
  $('#fregion').innerHTML = INVEST.choix('region', 'Région souhaitée', [['toute', 'Toute la Belgique'], ['wallonie', 'Wallonie'], ['bruxelles', 'Bruxelles'], ['flandre', 'Flandre']], 'toute');
  $('#fa').onsubmit = e => { e.preventDefault(); const f = e.target;
    INVEST.agir($('button', f), async () => {
      const r = await api('POST', 'demandes', Object.fromEntries(new FormData(f)));
      /* Le questionnaire, quand il est ouvert : il reprend cette demande, dans cet onglet seulement. */
      if (r.suite) { sessionStorage.setItem('inv_suite', r.suite); sessionStorage.setItem('inv_prenom', f.nom.value.trim().split(/\s+/)[0]); location.href = 'questionnaire/'; return; }
      $('#fzone').innerHTML = '<h3>Demande envoyée</h3><p style="margin-top:10px">Merci. Nous vous téléphonons dans les prochains jours.</p>';
    }); };

  /* Les textes et les photos du CMS de la landing (Investisseurs). Un texte vidé disparaît ; absent, celui de la page reste. */
  const apercu = new URLSearchParams(location.search).has('cms_preview');
  const cms = c => {
    $$('[data-t]').forEach(x => { const k = x.dataset.t, v = c.textes[k]; if (v !== undefined) { x.textContent = v; x.hidden = !v.trim(); } });
    const t = c.textes['marque.tableau'];
    if (t && t.trim()) $('#tmag').innerHTML = t.trim().split(/\n/).map(l => l.split('|').map(x => x.trim())).map(l => `<tr${/^ferm/i.test(l[2] || '') ? ' class="m"' : ''}>${[0, 1, 2].map(i => `<td>${es(l[i])}</td>`).join('')}</tr>`).join('');
    const rang = {};
    $$('[data-photo]').forEach(x => {
      const s = x.dataset.photo, p = c.photos.filter(q => q.slot === s)[rang[s] = (rang[s] ?? -1) + 1]; if (!p) return;
      const f = (p.chemin.match(/^img\/invest\/(.+)$/) || [])[1], src = f ? 'photos/' + f : INVEST.racine + 'api/cockpit/invest/photos/' + p.id + '?f=' + encodeURIComponent(p.chemin.split('/').pop());
      if (x.getAttribute('src') !== src) { x.style.objectPosition = ''; x.src = src; }
      x.alt = p.alt; x.dataset.cms = 'invest_photos:' + p.id;
    });
  };
  if (apercu) $$('[data-t]').forEach(x => { x.dataset.cms = 'invest_i18n:' + x.dataset.t; x.dataset.cmsF = 'value_fr'; });

  let d;
  try { d = await api('GET', 'public' + (apercu ? '?frais=1' : '')); } catch (e) { $('#muet').textContent = e.message; return; }
  if (d.cms) cms(d.cms);
  if (d.questionnaire) $('#fregion').innerHTML = '';
  if (d.actions) $('#actetat').textContent = 'Les actions sont difficiles à revendre';
  $('#aucun').hidden = d.projets;
  if (location.hash) { const c = document.getElementById(location.hash.slice(1)); if (c) c.scrollIntoView(); }
})();
