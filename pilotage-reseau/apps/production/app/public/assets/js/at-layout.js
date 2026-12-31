/*
 * [457] Gabarit commun (layouts/base.twig, page_components/header.view.php, layouts/bare.twig) : un seul script pour
 * la touche Entrée et le message bref (snackbar), au lieu de deux copies qui divergeaient (audit UX D-30).
 */
(function () {
    'use strict';
    // D-38 : Entrée n'est plus bloquée dans tous les champs texte. Elle reste bloquée là où un envoi accidentel coûte :
    // formulaire classique POST (page entière envoyée), formulaire sans bouton d'envoi (l'envoi implicite rechargerait la
    // page) et zone [data-no-enter]. Partout ailleurs (recherche, filtres, formulaires avec bouton « Zapisz », champ hors
    // formulaire) Entrée valide comme le bouton. [data-enter] la rend toujours libre ; Choices garde la sienne.
    window.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.keyCode !== 13) return;
        var t = e.target;
        if (!t || t.nodeName !== 'INPUT' || t.type !== 'text') return;
        if (t.closest('.choices') || t.closest('[data-enter]')) return;
        var form = t.form;
        var guarded = !!t.closest('[data-no-enter]');
        if (!guarded && form) {
            var post = (form.getAttribute('method') || '').toLowerCase() === 'post';
            var submit = form.querySelector('button:not([type]), button[type="submit"], input[type="submit"]');
            guarded = post || !submit;
        }
        if (guarded) e.preventDefault();
    }, true);
})();

/**
 * Message bref en bas de l'écran (D-40) : fond blanc bordé (succès) ou fond d'erreur, un mot, annoncé aux lecteurs
 * d'écran (role=status, aria-live). showSnack(ok, messageErreur, messageSucces) ; avec deux arguments, le message vaut
 * pour les deux cas. Un message long reste plus longtemps.
 */
function showSnack(resp, error_message, success_message) {
    var x = document.getElementById('snackbar');
    if (!x) return;
    x.setAttribute('role', resp ? 'status' : 'alert');
    x.setAttribute('aria-live', resp ? 'polite' : 'assertive');
    x.style.backgroundColor = '';
    x.classList.remove('is-ok', 'is-err');
    x.classList.add(resp ? 'is-ok' : 'is-err');
    x.textContent = resp ? (success_message || (arguments.length < 3 ? error_message : '') || 'Zapisano.') : (error_message || 'Nie udało się. Spróbuj ponownie.');
    x.classList.add('show');
    clearTimeout(showSnack._timer);
    showSnack._timer = setTimeout(function () { x.classList.remove('show'); }, Math.max(3000, x.textContent.length * 60));
}
