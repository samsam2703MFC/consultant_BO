/* Le banc des captures (04/12/2026) : le VRAI catalogue des manuels (formation/public/formation/catalogue/) servi en local,
 * ses lectures servies depuis le dépôt — aucune donnée inventée :
 *   - /formation/sop/liste et /formation/sop/fiche/{id} : les documents de formation/data/formation/ (articles, SOP,
 *     checklists du dépôt ; la base en ligne en a d'autres, la mise en pages est la même) ;
 *   - le registre des vidéos du dashboard : panel/public/dashboard/videos/videos.json, tel quel ;
 *   - /formation/mediatheque/liste : vide (les vidéos filmées sont en base, pas dans le dépôt) ;
 *   - /acces/moi : une session de magasin (la garde de la page).
 * Le site est assemblé par shared/bin/assembler_public.php puis servi par `php -S` (voir capturer.cjs). */
const fs = require('fs');
const path = require('path');

const DEPOT = path.resolve(__dirname, '../../../..');
const DATA = path.join(DEPOT, 'formation/data/formation');
const TYPES = ['Article', 'SOP', 'Mémo', 'Fiche', 'Checklist'];

function fichiers(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(e => {
    const p = path.join(dir, e.name);
    return e.isDirectory() ? fichiers(p) : e.name.endsWith('.json') ? [p] : [];
  });
}
function fichiersPhotos(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap(e => {
    const p = path.join(dir, e.name);
    return e.isDirectory() ? fichiersPhotos(p) : /\.(jpe?g|png|webp)$/i.test(e.name) ? [p] : [];
  });
}
const bi = x => (x && typeof x === 'object' ? { fr: x.fr || '', nl: x.nl || '' } : { fr: String(x || ''), nl: '' });

/** Les documents du dépôt, à la forme de foSopLigne (formation/src/sop.php) ; `contenu` : le fichier tel quel. */
function documents() {
  const vus = new Map();
  for (const f of fichiers(DATA)) {
    let j; try { j = JSON.parse(fs.readFileSync(f, 'utf8')); } catch (e) { continue; }
    if (!j || !j.id || !TYPES.includes(j.type) || !j.titre) continue;
    const etapes = (j.sections || []).reduce((n, s) => n + (s.etapes || []).length, 0);
    const photos = (j.sections || []).reduce((n, s) => n + (s.etapes || []).filter(e => e.photo).length, 0);
    vus.set(j.id, {
      ligne: {
        id: j.id, code: j.code || '', type: j.type, dossier: j.dossier || '', poste: j.poste || '', moment: j.moment || null,
        acces: j.acces || 'tous', partie: j.partie || (j.moment === 'ouverture' ? 'ouverture' : 'operationnel'), partieReglee: !!j.partie,
        statut: j.statut === 'brouillon' ? 'brouillon' : (j.statut || 'publiee'), version: j.version || '1.0', versionRevalider: '',
        langueOrigine: j.langue_origine || 'FR', trad: { fr: 'ok', nl: 'ok' }, competence: null,
        titre: bi(j.titre), objectif: bi(j.objectif), duree: j.duree || null, nbEtapes: etapes, nbPhotos: photos,
        majLe: null, majPar: null, classement: null,
      },
      contenu: j,
    });
  }
  return vus;
}

/** Les réponses de la fausse API ; undefined = 404. */
function api(DOCS) {
  return (p) => {
    if (p === '/acces/moi') return { connecte: true, role: 'franchise', nom: 'Magasin', shops: ['4'] };
    if (p === '/formation/sop/liste') {
      const sops = [...DOCS.values()].map(d => d.ligne).filter(s => s.statut !== 'brouillon');
      return { dossiers: [], sops, totaux: { sops: sops.length } };
    }
    const m = p.match(/^\/formation\/sop\/fiche\/([\w-]{1,32})$/);
    if (m) { const d = DOCS.get(m[1]); return d ? Object.assign({}, d.ligne, { contenu: d.contenu, versions: [], source: null }) : undefined; }
    if (p === '/formation/mediatheque/liste') return { videos: [] };
    if (p === '/formation/ref') return {};
    return undefined;
  };
}

/** Branche la fausse API et le portrait du Formateur sur un contexte Playwright. */
async function brancher(ctx) {
  const DOCS = documents();
  const rep = api(DOCS);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url());
    const p = u.pathname.replace(/^.*\/api\/cockpit/, '');
    const j = rep(p);
    if (j === undefined) return r.fulfill({ status: 404, contentType: 'application/json', body: '{"error":"absent du banc"}' });
    return r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(j) });
  });
  // Les photos des documents : celles du dépôt (formation/data/formation/*/photos/), que l'import range sous sop/photos/.
  const PHOTOS = new Map(fichiersPhotos(DATA).map(f => [path.basename(f), f]));
  await ctx.route('**/formation/sop/photos/*', async r => {
    const nom = decodeURIComponent(new URL(r.request().url()).pathname.split('/').pop());
    const f = PHOTOS.get(nom);
    return f ? r.fulfill({ status: 200, contentType: 'image/jpeg', body: fs.readFileSync(f) }) : r.continue();
  });
  return DOCS;
}

module.exports = { brancher, documents, DEPOT };
