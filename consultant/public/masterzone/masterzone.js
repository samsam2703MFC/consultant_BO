/* La page du Franchisé Master (/masterzone/, 03/12/2026) : ce que le Master regarde lui-même. Sa rémunération (1 % du CA
 * HT du mois ; 0,5 % du CA HT cumulé de l'année si le scoring et l'objectif de CA de l'année sont atteints), le scoring
 * de ses magasins (note Google, % de l'objectif de CA, notes des tâches, visite de marque ; le mois, puis mois par mois),
 * sa zone, ce que la marque demande, ses actions fantômes. Lecture seule, par son lien personnel :
 * GET api/cockpit/masterzone/public?m=&jeton=&mois= (consultant/src/masters.php, mstRoutePublique). La page elle-même :
 * assets/js/masters-page.js, la même que la Vue du Master du cockpit. */
import { geoCharger } from './assets/js/masters-carte.js';
import { pageMaster } from './assets/js/masters-page.js';

const Q = new URLSearchParams(location.search);
const $ = id => document.getElementById(id);
const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const moisNom = m => m ? MOIS[+m.slice(5, 7) - 1] + ' ' + m.slice(0, 4) : '';

let G = null, D = null;

function lire(){
  const p = new URLSearchParams({ m: Q.get('m') || '', jeton: Q.get('jeton') || '' });
  if (Q.get('mois')) { p.set('mois', Q.get('mois')); }
  $('page').innerHTML = '<div class="card mz-etat">Lecture de votre zone…</div>';
  return fetch('api/cockpit/masterzone/public?' + p.toString(), { credentials: 'omit' })
    .then(r => r.json().catch(() => ({ error: 'Le serveur n’a pas répondu : réessayez dans un instant.' })))
    .then(d => { D = d; rendre(); })
    .catch(() => { D = { error: 'Le serveur n’a pas répondu : réessayez dans un instant.' }; rendre(); });
}

function rendre(){
  if (!D || D.error) {
    $('page').innerHTML = `<div class="card mz-etat ko">${esc((D && D.error) || 'Lien incomplet.')}</div>`;
    return;
  }
  const X = D.master;
  document.title = 'Ma zone — ' + X.nom;
  $('titre').textContent = X.nom + (X.region ? ' · ' + X.region : '');
  // Le mois : les 12 derniers mois clos et le mois en cours.
  const auj = new Date(), opts = [];
  for (let i = 0; i < 13; i++) { const d = new Date(auj.getFullYear(), auj.getMonth() - i, 1); opts.push(d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0')); }
  $('outils').innerHTML = `<label>Mois <select id="mois">${opts.map((m, i) => `<option value="${m}"${m === D.mois ? ' selected' : ''}>${moisNom(m)}${i ? '' : ' (en cours)'}</option>`).join('')}</select></label>`;
  $('mois').onchange = e => { Q.set('mois', e.target.value); history.replaceState(null, '', '?' + Q.toString()); lire(); };

  $('page').innerHTML = pageMaster(D, G);
}

if (!Q.get('m') || !Q.get('jeton')) { D = { error: 'Ouvrez cette page par le lien personnel que le siège vous a envoyé.' }; rendre(); }
else {
  lire();
  geoCharger('assets/geo/').then(g => { G = g; if (D && !D.error) { rendre(); } }).catch(() => {});
}
