/* Se connecter, ou choisir son mot de passe depuis le lien d'invitation (#invitation=…, retiré de l'adresse aussitôt lu). */
(function () {
  const { $, api } = INVEST, jeton = (location.hash.match(/^#invitation=([a-f0-9]{48})$/) || [])[1];
  if (jeton) history.replaceState(null, '', location.pathname);
  const vers = (new URLSearchParams(location.search).get('vers') || '').match(/^\d{1,9}$/);
  const entrer = r => { location.href = r.vers + (vers && r.vers === '../espace/' ? '#projet/' + vers[0] : ''); };
  if (jeton) {
    $('#z').innerHTML = '<h3>Choisissez votre mot de passe</h3><form><label class="ch">Mot de passe<input type="password" name="a" required minlength="10" autocomplete="new-password"></label><label class="ch">Encore une fois<input type="password" name="b" required autocomplete="new-password"></label><p class="s m">Dix caractères au moins.</p><button class="btn">Ouvrir mon espace</button><p class="err" role="alert"></p></form>';
    $('form').onsubmit = e => { e.preventDefault(); const f = e.target; INVEST.agir($('button', f), async () => { if (f.a.value !== f.b.value) throw new Error('Les deux mots de passe sont différents.'); entrer(await api('POST', 'connexion/motdepasse', { jeton, motDePasse: f.a.value })); }); };
    return;
  }
  $('#z').innerHTML = '<h3>Se connecter</h3><form><label class="ch">E-mail<input type="email" name="email" required autocomplete="username"></label><label class="ch">Mot de passe<input type="password" name="m" required autocomplete="current-password"></label><button class="btn">Se connecter</button><p class="err" role="alert"></p></form><p class="s m" style="margin-top:16px">Mot de passe oublié ? Appelez-nous, nous vous envoyons un nouveau lien.</p><a class="lien" href="../#acces">Demander un accès</a>';
  $('form').onsubmit = e => { e.preventDefault(); const f = e.target; INVEST.agir($('button', f), async () => entrer(await api('POST', 'connexion', { email: f.email.value, motDePasse: f.m.value }))); };
})();
