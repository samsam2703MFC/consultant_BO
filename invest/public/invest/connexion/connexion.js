/* Se connecter, ou choisir son mot de passe depuis le lien d'invitation (#invitation=…, retiré de l'adresse aussitôt lu).
   Dans les deux cas, un code arrive ensuite par SMS : sans lui, rien ne s'ouvre. */
(function () {
  const { $, api } = INVEST, jeton = (location.hash.match(/^#invitation=([a-f0-9]{48})$/) || [])[1];
  if (jeton) history.replaceState(null, '', location.pathname);
  const vers = (new URLSearchParams(location.search).get('vers') || '').match(/^\d{1,9}$/);
  const entrer = r => { location.href = r.vers + (vers && r.vers === '../espace/' ? '#projet/' + vers[0] : ''); };
  let minuteur;
  function code(r) {
    clearInterval(minuteur);
    let j = r.jeton;
    $('#z').innerHTML = `<h3>Votre code</h3><p style="margin:8px 0 18px">Nous l'avons envoyé par SMS au numéro qui finit par ${INVEST.es(r.numero)}.</p><form><label class="ch">Code à 6 chiffres<input class="code" name="c" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]{6,7}"></label><button class="btn">Ouvrir mon espace</button><p class="err" role="alert"></p></form><p class="s" style="margin-top:16px"><button type="button" class="lien" id="encore" style="padding:0"></button><span class="m" id="attente"></span></p><p class="s m" style="margin-top:8px">Vous avez changé de numéro ? Appelez-nous.</p>`;
    const f = $('form'), b = $('button', f), e = $('#encore'), a = $('#attente');
    const compter = n => { clearInterval(minuteur); const dire = () => { e.hidden = n > 0; a.textContent = n > 0 ? `Nouveau code possible dans ${n} s` : ''; if (n-- <= 0) clearInterval(minuteur); }; e.textContent = 'Recevoir un nouveau code'; dire(); minuteur = setInterval(dire, 1000); };
    compter(r.attente); f.c.focus();
    const refuse = x => { if (x.recommencer) { clearInterval(minuteur); f.querySelectorAll('input,button').forEach(y => { y.disabled = true; }); e.hidden = true; a.innerHTML = '<a class="lien" href="./">Recommencer la connexion</a>'; } throw x; };
    f.onsubmit = ev => { ev.preventDefault(); INVEST.agir(b, async () => { try { entrer(await api('POST', 'connexion/code', { jeton: j, code: f.c.value })); } catch (x) { f.c.value = ''; f.c.focus(); refuse(x); } }); };
    f.c.oninput = () => { if (/^\d{6}$/.test(f.c.value.replace(/\s/g, '')) && !b.disabled) f.requestSubmit(); };
    e.onclick = () => { const z = $('.err', f); z.textContent = ''; e.disabled = true; api('POST', 'connexion/renvoyer', { jeton: j }).then(n => { j = n.jeton; f.c.value = ''; compter(n.attente); f.c.focus(); }).catch(x => { z.textContent = x.message; try { refuse(x); } catch (y) { /* déjà écrit */ } }).finally(() => { e.disabled = false; }); };
  }
  if (jeton) {
    $('#z').innerHTML = '<h3>Choisissez votre mot de passe</h3><form><label class="ch">Mot de passe<input type="password" name="a" required minlength="10" autocomplete="new-password"></label><label class="ch">Encore une fois<input type="password" name="b" required autocomplete="new-password"></label><p class="s m">Dix caractères au moins. Vous recevez ensuite un code par SMS.</p><button class="btn">Continuer</button><p class="err" role="alert"></p></form>';
    $('form').onsubmit = e => { e.preventDefault(); const f = e.target; INVEST.agir($('button', f), async () => { if (f.a.value !== f.b.value) throw new Error('Les deux mots de passe sont différents.'); code(await api('POST', 'connexion/motdepasse', { jeton, motDePasse: f.a.value })); }); };
    return;
  }
  $('#z').innerHTML = '<h3>Se connecter</h3><form><label class="ch">E-mail<input type="email" name="email" required autocomplete="username"></label><label class="ch">Mot de passe<input type="password" name="m" required autocomplete="current-password"></label><button class="btn">Continuer</button><p class="err" role="alert"></p></form><p class="s m" style="margin-top:16px">Mot de passe oublié ? Appelez-nous, nous vous envoyons un nouveau lien.</p><a class="lien" href="../#acces">Demander un accès</a>';
  $('form').onsubmit = e => { e.preventDefault(); const f = e.target; INVEST.agir($('button', f), async () => code(await api('POST', 'connexion', { email: f.email.value, motDePasse: f.m.value }))); };
})();
