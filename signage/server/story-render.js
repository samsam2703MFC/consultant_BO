// Stories Facebook / Instagram (18/12/2026, plan « publication FB et IG par le
// community manager », tâche 7) : un film à scènes de la régie rejoué en
// 1080 × 1920 et rendu en MP4 H.264 à 30 images/s.
//
// Le dessin est celui des écrans (public/js/scenes.js, drawScene) : un Chromium
// sans écran (playwright-core) ouvre public/render-story.html servi par la
// régie elle-même, et pour chaque image i dessine l'instant i / 30 puis rend le
// canevas en PNG ; ffmpeg en fait le MP4. Rien n'est joué en temps réel : la
// même scène donne toujours le même film. Un calque vidéo est calé sur
// l'instant de l'image (currentTime, attente de « seeked »).
//
// Rangement : OVHcloud Object Storage (server/s3.js), clés stories/<id>.mp4 et
// stories/<id>.jpg, lisibles par tous (Meta va chercher le fichier) ; sans
// stockage configuré, dans <dossier de la base>/stories/, servi par la régie à
// /stories/<id>.mp4 (développement).
//
// Rendu impossible (film sans scènes, média absent, Chromium ou ffmpeg
// manquant, stockage en panne, plus de 120 s) : le rendu finit en « erreur »
// avec une phrase claire. Un MP4 n'est rangé qu'une fois ffmpeg sorti sans
// erreur : jamais de story vide ni de fichier tronqué.
//
// Réglages (facultatifs, /etc/signage/signage.env) :
//   SIG_CHROMIUM_PATH       binaire Chromium (défaut : celui de playwright-core,
//                           cherché dans PLAYWRIGHT_BROWSERS_PATH)
//   SIG_FFMPEG_PATH         binaire ffmpeg (défaut : « ffmpeg » du PATH)
//   SIG_STORY_TIMEOUT_S     durée maximale d'un rendu (défaut 120 s)
import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, statSync, unlinkSync, renameSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { getDb, DB_PATH, loadModules, loadPlaylists } from './db.js';
import { normScenes, scenesDuration } from '../public/js/scenes.js';
import { s3Config, s3Configured, s3Target, putObject } from './s3.js';
import { hfPret, hfDeposer, hfGenerer, hfAttendre, hfTelecharger, HF_ENDPOINT_DEFAUT, HfError } from './higgsfield.js';

export const STORY_W = 1080;
export const STORY_H = 1920;
export const STORY_FPS = 30;
export const STORIES_DIR = join(dirname(DB_PATH), 'stories');
export const STORY_ID_RE = /^[a-f0-9]{24}$/;
const timeoutS = () => Math.max(5, parseInt(process.env.SIG_STORY_TIMEOUT_S, 10) || 120);
const ffmpegBin = () => process.env.SIG_FFMPEG_PATH || 'ffmpeg';
const nowIso = () => new Date().toISOString();

// Ce que l'API de la régie fournit (fonctions de server/api.js, sans import
// circulaire) : le film d'un magasin tel que la visionneuse le sert, et la
// finition d'un snapshot pour un magasin (prix, langue, traductions).
const hooks = { storeFilm: null, forStore: null, selfBase: null };
export function storyHooks(h) { Object.assign(hooks, h); }

export class StoryError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}

// ---------------------------------------------------------------------------
// Films proposables.
const isSceneFilm = (m) => m && m.type === 'scenes' && Array.isArray(m.scenes) && m.scenes.length > 0;
const r1 = (n) => Math.round(n * 10) / 10;
const filmEntry = (m, kind) => ({ id: m.id, name: m.name || '', duration: r1(scenesDuration(m.scenes)), kind });

// Magasin de la régie : son id, sinon son nom (ou le magasin de l'ERP) comme
// l'assistant vidéo rattache les boutiques du Marketing.
export function resolveStore({ storeId, storeName, erpShopId }, matcher) {
  const db = getDb();
  const id = String(storeId || '').trim();
  if (id) {
    const row = db.prepare("SELECT id, name FROM mar_sig_stores WHERE id = ? AND id != 'st-new'").get(id);
    if (row) return row;
  }
  if ((storeName || erpShopId) && matcher) {
    const hit = matcher().of({ shop_name: storeName || '', erp_shop_id: erpShopId != null && erpShopId !== '' ? erpShopId : null });
    if (hit) return db.prepare('SELECT id, name FROM mar_sig_stores WHERE id = ?').get(hit.storeId) || null;
  }
  return null;
}

// Modules d'un snapshot qui passent (playlist), éléments « scènes » seulement.
function playingSceneIds(snap) {
  if (!snap || !Array.isArray(snap.modules)) return [];
  const ids = Array.isArray(snap.playlist) && snap.playlist.length ? new Set(snap.playlist) : null;
  return snap.modules.filter((m) => isSceneFilm(m) && (!ids || ids.has(m.id))).map((m) => m.id);
}

export function listStoryFilms({ storeId, source }) {
  const lib = loadModules();
  const byId = new Map(lib.map((m) => [m.id, m]));
  if (source === 'video_ecran') {
    const db = getDb();
    const ids = [];
    const out = hooks.storeFilm ? hooks.storeFilm(storeId) : null;
    if (out && out.status === 200) ids.push(...playingSceneIds(out.json));
    // Chaque écran du magasin : la version qui lui est assignée.
    const vers = db.prepare('SELECT DISTINCT assigned_ver AS v FROM mar_sig_players WHERE store_id = ? AND assigned_ver IS NOT NULL').all(storeId);
    for (const { v } of vers) {
      const row = db.prepare("SELECT payload FROM mar_sig_snapshots WHERE kind = 'playlist' AND version = ?").get(v);
      if (row) { try { ids.push(...playingSceneIds(JSON.parse(row.payload))); } catch { /* snapshot illisible */ } }
    }
    return [...new Set(ids)].map((id) => byId.get(id)).filter(isSceneFilm).map((m) => filmEntry(m, 'video_ecran'));
  }
  // Mes animations : tous les films à scènes, le plus récent d'abord (date
  // d'enregistrement du film de l'assistant qui le porte, puis ordre de la
  // bibliothèque, où un élément nouveau arrive en dernier).
  const saved = new Map();
  for (const p of loadPlaylists()) {
    const at = (p.wizard && p.wizard.savedAt) || '';
    for (const id of [...(p.wizard && Array.isArray(p.wizard.moduleIds) ? p.wizard.moduleIds : []), ...(p.items || [])]) {
      if (at > (saved.get(id) || '')) saved.set(id, at);
    }
  }
  return lib.map((m, i) => ({ m, i })).filter(({ m }) => isSceneFilm(m))
    .sort((a, b) => (saved.get(b.m.id) || '').localeCompare(saved.get(a.m.id) || '') || b.i - a.i)
    .map(({ m }) => filmEntry(m, 'animation'));
}

// ---------------------------------------------------------------------------
// Rendus : table mar_sig_story_render, file en mémoire (un rendu à la fois).
const queue = [];
let running = null;
const setRow = (id, patch) => {
  const keys = Object.keys(patch);
  getDb().prepare(`UPDATE mar_sig_story_render SET ${keys.map((k) => `${k} = ?`).join(', ')}, updated_at = ? WHERE id = ?`)
    .run(...keys.map((k) => patch[k]), nowIso(), id);
};

// Au démarrage : un rendu en cours quand le service s'est arrêté ne reprendra pas.
export function recoverStoryRenders() {
  // Les dépôts de la veille s'en vont au démarrage : ils ne servent qu'au travail du moment.
  try { purgeVideoSources(); } catch { /* la base dira mieux */ }
  try {
    getDb().prepare("UPDATE mar_sig_story_render SET status = 'erreur', error = ?, updated_at = ? WHERE status IN ('attente', 'rendu')")
      .run('rendu interrompu par un redémarrage de la régie : relancez-le', nowIso());
  } catch { /* table absente : rien à reprendre */ }
}

// Le film tel que le magasin le montre : scènes (traductions validées, langue
// du magasin) et lignes de prix du magasin, comme à la diffusion.
function storyJob(filmId, store) {
  const mod = loadModules().find((m) => m.id === filmId);
  if (!mod) throw new StoryError(404, `film inconnu : ${filmId}`);
  if (!isSceneFilm(mod)) throw new StoryError(422, 'ce film n’a pas de scènes (ancien film à modules) : il ne peut pas devenir une story');
  const priced = mod.scenes.some((sc) => (sc.layers || []).some((l) => l.kind === 'price' && l.productId));
  if (priced && !store) throw new StoryError(422, 'magasin requis : ce film montre un prix, celui du magasin');
  const snap = { modules: [JSON.parse(JSON.stringify(mod))], playlist: [mod.id] };
  if (store && hooks.forStore) hooks.forStore(snap, store.id);
  const m = snap.modules[0];
  const scenes = normScenes(m.scenes);
  return { filmId, storeId: store ? store.id : '', name: m.name || '', scenes, items: m.items || [], duration: scenesDuration(scenes) };
}

export function startStoryRender({ filmId, store }) {
  const job = storyJob(String(filmId || ''), store);
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, job.filmId, job.storeId, 'attente', at, at);
  queue.push({ id, job });
  pump();
  return { id };
}

// Posts animés du Social (18/12/2026, src/anime.php du Marketing) : un SVG animé
// par CSS (polices et images incluses), rejoué image par image et rendu en MP4
// comme une story. Même file, même table (film_id « svg »), mêmes fichiers.
export const SVG_MAX = 20 * 1024 * 1024;
export function startSvgRender({ svg, duree, largeur, hauteur, fond }) {
  const src = String(svg || '').replace(/^\uFEFF/, '').replace(/^\s*<\?xml[^>]*\?>\s*/, '');
  if (!/^<svg[\s>]/.test(src)) throw new StoryError(422, 'svg attendu : un dessin qui commence par <svg');
  if (Buffer.byteLength(src) > SVG_MAX) throw new StoryError(413, 'dessin trop lourd (20 Mo au plus)');
  const d = Number(duree);
  if (!(d >= 1 && d <= 40)) throw new StoryError(422, 'duree attendue : de 1 à 40 secondes');
  const w = Math.round(Number(largeur) || 1080);
  const h = Math.round(Number(hauteur) || 1350);
  if (w < 200 || w > 1920 || h < 200 || h > 1920 || w % 2 || h % 2) throw new StoryError(422, 'largeur et hauteur attendues : paires, de 200 à 1920');
  // Le film qui passe dessous (01/01/2027) : une source déposée, pas une adresse.
  const f = fond == null || fond === '' ? null : String(fond);
  if (f !== null && !/^[a-f0-9]{24}$/.test(f)) throw new StoryError(422, 'fond attendu : l’identifiant d’une source déposée');
  if (f !== null && !sourceFile(f)) throw new StoryError(404, 'fond inconnu : la source a expiré ou n’a jamais été déposée');
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, 'svg', '', 'attente', at, at);
  queue.push({ id, job: { kind: 'svg', svg: src, duration: d, w, h, posterAt: d * 0.6, fond: f } });
  pump();
  return { id };
}

// Un film composé HORS de l'éditeur (01/01/2027, les films au trait du community
// manager : trooper/src/film.php) : ses scènes arrivent telles quelles, dans la
// forme de l'éditeur, et passent par normScenes comme celles d'un film enregistré
// — un média qui n'est pas de la régie en est écarté là, pas ici. Même file, même
// table (film_id « trait »), mêmes fichiers que les stories.
export const TRAIT_DUREE_MAX = 40;
function traitScenes(scenes) {
  if (!Array.isArray(scenes) || !scenes.length) throw new StoryError(422, 'scenes attendues : la liste des scènes du film');
  if (scenes.length > 20) throw new StoryError(422, 'scènes : 20 au plus');
  const out = normScenes(scenes);
  const d = scenesDuration(out);
  if (!(d > 0)) throw new StoryError(422, 'ce film ne dure rien : chaque scène a besoin de sa durée');
  if (d > TRAIT_DUREE_MAX) throw new StoryError(422, `film trop long : ${TRAIT_DUREE_MAX} secondes au plus`);
  return { scenes: out, duration: d };
}

export function startScenesRender({ scenes, nom }) {
  const { scenes: sc, duration } = traitScenes(scenes);
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, 'trait', '', 'attente', at, at);
  queue.push({ id, job: { filmId: 'trait', storeId: '', name: String(nom || ''), scenes: sc, items: [], duration, leger: true } });
  pump();
  return { id };
}

// ---------------------------------------------------------------------------
// Couper, monter, extraire un instant (01/01/2027, lot 3 des films au trait).
//
// Sam : « récupérer des morceaux de film dans la médiathèque et des illustrations
// dynamiques dans la médiathèque » et « générer dans le social des posts et des
// animations et des mini-films en fonction des films de la médiathèque ».
//
// La régie est le seul endroit du dépôt qui tient ffmpeg : c'est donc elle qui
// coupe un morceau, met deux à quatre morceaux bout à bout et tire l'image d'un
// instant. Elle ne va JAMAIS chercher un fichier sur le réseau : le Social, qui a
// déjà le fichier, le dépose ici (`/films-trait/sources`), et tout le reste se
// fait par identifiant. Une porte pour les octets, aucune adresse à suivre.
//
// Un dépôt est une ligne de plus dans la même table (film_id « source »), rangée
// avec les rendus, servie comme eux, et balayée au bout d'un jour.
export const SOURCE_MAX = 200 * 1024 * 1024;
const SOURCE_TTL_MS = 24 * 3600 * 1000;
export const CLIP_MAX_S = 60;
export const MONTAGE_MIN = 2;
export const MONTAGE_MAX = 4;
// Le fond des bandes quand un morceau n'a pas le format du montage. Jamais de
// noir (règle de Sam du 27/12/2026) : le crème de la charte.
const MONTAGE_FOND = '0xF5EFE4';

// Les octets sont-ils une vidéo ? Lu dans l'en-tête, jamais dans un type annoncé.
function sniffVideo(buf) {
  if (!buf || buf.length < 16) return null;
  if (buf.slice(4, 8).toString('latin1') === 'ftyp') return 'mp4';
  if (buf[0] === 0x1a && buf[1] === 0x45 && buf[2] === 0xdf && buf[3] === 0xa3) return 'webm';
  return null;
}

/** Dépose un fichier vidéo ; rend son identifiant. Rien n'est rendu ni encodé. */
export function saveVideoSource(buffer, nom) {
  if (!Buffer.isBuffer(buffer) || !buffer.length) throw new StoryError(422, 'fichier vidéo attendu dans le corps de la requête');
  if (buffer.length > SOURCE_MAX) throw new StoryError(413, `vidéo trop lourde (${Math.round(SOURCE_MAX / 1048576)} Mo au plus)`);
  if (!sniffVideo(buffer)) throw new StoryError(422, 'ce fichier n’est pas une vidéo (MP4, MOV ou WebM attendus)');
  purgeVideoSources();
  mkdirSync(STORIES_DIR, { recursive: true });
  const id = randomBytes(12).toString('hex');
  const file = join(STORIES_DIR, `${id}.mp4`);
  writeFileSync(file, buffer);
  const at = nowIso();
  const bp = hooks.basePath ? hooks.basePath() : '';
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, url, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
    .run(id, 'source', String(nom || '').slice(0, 120), 'pret', `${bp}/stories/${id}.mp4`, at, at);
  return { id, bytes: buffer.length };
}

/** Les dépôts d'hier s'en vont : ils ne servent qu'au travail du moment. */
export function purgeVideoSources() {
  const limite = new Date(Date.now() - SOURCE_TTL_MS).toISOString();
  const db = getDb();
  const vieux = db.prepare('SELECT id FROM mar_sig_story_render WHERE film_id = ? AND created_at < ?').all('source', limite);
  for (const { id } of vieux) {
    try { unlinkSync(join(STORIES_DIR, `${id}.mp4`)); } catch { /* déjà parti */ }
    db.prepare('DELETE FROM mar_sig_story_render WHERE id = ?').run(id);
  }
  return vieux.length;
}

/** Le fichier d'un dépôt ou d'un rendu déjà fait ; erreur claire s'il n'est plus là. */
function sourceFile(id) {
  if (!STORY_ID_RE.test(String(id || ''))) throw new StoryError(422, 'source attendue : l’identifiant d’un fichier déposé');
  const r = getDb().prepare('SELECT id, status FROM mar_sig_story_render WHERE id = ?').get(String(id));
  if (!r) throw new StoryError(404, `source inconnue : ${id}`);
  if (r.status !== 'pret') throw new StoryError(409, 'cette source n’est pas prête : son rendu est en cours ou a échoué');
  const file = join(STORIES_DIR, `${id}.mp4`);
  if (!existsSync(file)) throw new StoryError(410, 'le fichier de cette source n’est plus sur ce serveur : redéposez-le');
  return file;
}

/** Les bornes d'un morceau, en secondes. */
function bornes(de, a, quoi = 'le morceau') {
  const d = Math.max(0, Number(de) || 0);
  const f = Number(a);
  if (!(f > d)) throw new StoryError(422, `${quoi} : « a » doit venir après « de »`);
  const duree = f - d;
  if (duree > CLIP_MAX_S) throw new StoryError(422, `${quoi} : ${CLIP_MAX_S} secondes au plus`);
  if (duree < 0.2) throw new StoryError(422, `${quoi} : au moins deux dixièmes de seconde`);
  return { de: d, duree };
}

/** La taille de sortie, paire et raisonnable. */
function taille(largeur, hauteur, parDefaut = [STORY_W, STORY_H]) {
  const w = Math.round(Number(largeur) || parDefaut[0]);
  const h = Math.round(Number(hauteur) || parDefaut[1]);
  if (w < 200 || w > 1920 || h < 200 || h > 1920 || w % 2 || h % 2) throw new StoryError(422, 'largeur et hauteur attendues : paires, de 200 à 1920');
  return { w, h };
}

// La version légère garde le format du film : 720 de large en portrait, 720 de
// haut en paysage — jamais un 720 × 1280 plaqué sur une vidéo couchée.
function legerTaille(job) {
  const w = job.w || STORY_W;
  const h = job.h || STORY_H;
  return w <= h ? `720:${Math.round((720 * h) / w / 2) * 2}` : `${Math.round((720 * w) / h / 2) * 2}:720`;
}

/** Un morceau : l'extrait d'un film déjà déposé, coupé à l'entrée et à la sortie. */
export function startClipRender({ source, de, a, nom, largeur, hauteur, son }) {
  // La forme d'abord (422), l'existence ensuite (404) : on ne va pas chercher un
  // fichier pour des bornes qui ne tiennent pas.
  const { de: debut, duree } = bornes(de, a);
  const { w, h } = taille(largeur, hauteur);
  const file = { file: sourceFile(source) };
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, 'morceau', '', 'attente', at, at);
  queue.push({ id, job: { kind: 'coupe', ...file, de: debut, duration: duree, w, h, name: String(nom || ''), leger: true, son: son !== false } });
  pump();
  return { id };
}

/** Un mini-film monté : deux à quatre morceaux bout à bout, dans l'ordre donné. */
export function startMontageRender({ morceaux, nom, largeur, hauteur }) {
  if (!Array.isArray(morceaux) || morceaux.length < MONTAGE_MIN || morceaux.length > MONTAGE_MAX) {
    throw new StoryError(422, `morceaux attendus : de ${MONTAGE_MIN} à ${MONTAGE_MAX}`);
  }
  const { w, h } = taille(largeur, hauteur);
  let duree = 0;
  const pieces = morceaux.map((p, i) => {
    // Sans bornes, le morceau passe en entier : sa durée est lue au rendu.
    const coupe = p && (p.de !== undefined || p.a !== undefined) ? bornes(p.de, p.a, `morceau ${i + 1}`) : null;
    duree += coupe ? coupe.duree : 0;
    return { file: sourceFile(p && p.source), ...(coupe || {}) };
  });
  if (duree > CLIP_MAX_S) throw new StoryError(422, `mini-film trop long : ${CLIP_MAX_S} secondes au plus`);
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, 'montage', '', 'attente', at, at);
  queue.push({ id, job: { kind: 'montage', pieces, w, h, name: String(nom || ''), leger: true } });
  pump();
  return { id };
}

/**
 * L'image d'un instant, tout de suite : ni file d'attente, ni fichier gardé.
 * C'est elle qui devient le FOND d'un visuel (§9.2 de la spec) — le produit, lui,
 * reste la vraie photo posée par-dessus.
 */
/**
 * La frise d'un film : une image toutes les `pas` secondes, en JPEG base64.
 * C'est ce qu'on regarde pour décider où couper (§10). Rien n'est gardé.
 * Bornée à FRISE_MAX images : une frise n'est pas un rendu, elle doit être rapide.
 */
export const FRISE_MAX = 40;
export async function videoFrise({ source, duree, pas, largeur }) {
  const d = Math.max(0, Number(duree) || 0);
  if (d <= 0) throw new StoryError(422, 'durée du film attendue');
  const p = Math.max(0.2, Number(pas) || 1);
  const n = Math.min(FRISE_MAX, Math.max(1, Math.ceil(d / p)));
  const l = Math.min(480, Math.max(60, Math.round(Number(largeur) || 120)));
  const images = [];
  for (let i = 0; i < n; i += 1) {
    // Le milieu de la tranche : une image prise à 0 s tombe souvent sur un fondu d'ouverture.
    const t = Math.min(d - 0.05, i * p + p / 2);
    try {
      // eslint-disable-next-line no-await-in-loop
      images.push(await videoInstant({ source, t, largeur: l }));
    } catch {
      // Au-delà de la fin du film : la frise s'arrête là. La durée est DÉCLARÉE par
      // l'appelant ; si elle est trop longue, on rend ce qu'on a vu plutôt que rien.
      break;
    }
  }
  if (images.length === 0) throw new StoryError(422, 'aucune image : ce film est vide ou illisible');

  return { images, pas: p, duree: d };
}

export async function videoInstant({ source, t, largeur }) {
  const file = sourceFile(source);
  const at = Math.max(0, Number(t) || 0);
  const l = Math.min(2048, Math.max(200, Math.round(Number(largeur) || 1080)));
  await checkFfmpeg();
  mkdirSync(STORIES_DIR, { recursive: true });
  const jpg = join(STORIES_DIR, `${randomBytes(12).toString('hex')}.instant.jpg`);
  const state = { ffmpeg: null, files: [jpg] };
  try {
    await runFfmpeg(['-hide_banner', '-loglevel', 'error', '-y', '-ss', at.toFixed(3), '-i', file,
      '-frames:v', '1', '-vf', `scale=${l}:-2`, '-q:v', '3', jpg], state).done;
    if (!existsSync(jpg) || statSync(jpg).size === 0) throw new StoryError(422, `aucune image à ${at.toFixed(1)} s : cet instant est au-delà du film`);
    return { image: `data:image/jpeg;base64,${readFileSync(jpg).toString('base64')}`, t: at, largeur: l };
  } finally {
    try { unlinkSync(jpg); } catch { /* déjà parti */ }
  }
}

// Le rendu d'une coupe ou d'un montage : ffmpeg seul, sans Chromium.
//
// Une coupe est RÉENCODÉE, jamais copiée : une copie se recale sur l'image clé la
// plus proche et rend un morceau qui ne commence pas où on l'a dit. Un montage
// passe par le filtre `concat`, chaque morceau mis au format du mini-film — en
// entier, jamais déformé : ce qui manque est comblé en crème.
async function renderCut(id, job, state) {
  await checkFfmpeg();
  mkdirSync(STORIES_DIR, { recursive: true });
  const mp4 = join(STORIES_DIR, `${id}.mp4`);
  const jpg = join(STORIES_DIR, `${id}.jpg`);
  const tmp = join(STORIES_DIR, `${id}.part.mp4`);
  state.files.push(tmp, mp4, jpg);

  const miseAuFormat = `scale=${job.w}:${job.h}:force_original_aspect_ratio=decrease,pad=${job.w}:${job.h}:(ow-iw)/2:(oh-ih)/2:color=${MONTAGE_FOND},setsar=1,fps=${STORY_FPS}`;
  const args = ['-hide_banner', '-loglevel', 'error', '-y'];
  let filtre;
  if (job.kind === 'coupe') {
    args.push('-ss', job.de.toFixed(3), '-t', job.duration.toFixed(3), '-i', job.file);
    filtre = `[0:v]${miseAuFormat}[out]`;
  } else if (job.kind === 'montage') {
    job.pieces.forEach((p) => {
      if (p.de !== undefined) args.push('-ss', p.de.toFixed(3), '-t', p.duree.toFixed(3));
      args.push('-i', p.file);
    });
    const etapes = job.pieces.map((_, i) => `[${i}:v]${miseAuFormat}[v${i}]`).join(';');
    const lien = job.pieces.map((_, i) => `[v${i}]`).join('');
    filtre = `${etapes};${lien}concat=n=${job.pieces.length}:v=1:a=0[out]`;
  } else {
    throw new StoryError(500, `genre de coupe inconnu : ${job.kind}`);
  }
  args.push('-filter_complex', filtre, '-map', '[out]');
  // Le son : une coupe garde celui du film dont elle sort, s'il en a un
  // (`-map 0:a?` : le « ? » laisse passer un film muet sans faire échouer ffmpeg).
  // Un montage reste muet : ses morceaux viennent de films différents.
  if (job.kind === 'coupe' && job.son !== false) args.push('-map', '0:a?', '-c:a', 'aac', '-b:a', '128k');
  else args.push('-an');
  args.push('-c:v', 'libx264', '-preset', 'fast', '-crf', '20', '-maxrate', '4M', '-bufsize', '8M',
    '-pix_fmt', 'yuv420p', '-r', String(STORY_FPS), '-movflags', '+faststart', '-f', 'mp4', tmp);

  await runFfmpeg(args, state).done;
  if (!existsSync(tmp) || statSync(tmp).size === 0) throw new StoryError(500, 'ffmpeg n’a rien écrit');
  renameSync(tmp, mp4);
  return finishVideo(id, { ...job, posterAt: job.duration ? Math.min(1, job.duration / 2) : 0.5 }, state, mp4, jpg);
}

// ---------------------------------------------------------------------------
// Le décor IA (01/01/2027, lot 4 ; Sam : « Code le je mettrai la clé »).
//
// Higgsfield fait le DÉCOR, et lui seul. Le trait, la vraie photo du produit et
// les textes se posent par-dessus, ici, comme avant — la règle du 27/12/2026 :
// « un générateur redessine le produit s'il le crée lui-même ».
//
// La première image est faite PAR LA RÉGIE : un aplat de la charte, à la taille
// demandée. C'est ce qui ancre le décor dans la palette au lieu d'espérer qu'un
// modèle lise une couleur dans une phrase — et c'est la méthode que Sam a
// trouvée à la main le 27/12 : partir d'une image, laisser l'IA porter le
// mouvement.
async function renderDecor(id, job, state) {
  await checkFfmpeg();
  if (!hfPret()) throw new StoryError(503, 'aucune clé Higgsfield sur ce serveur : la génération reste fermée');
  mkdirSync(STORIES_DIR, { recursive: true });
  const mp4 = join(STORIES_DIR, `${id}.mp4`);
  const jpg = join(STORIES_DIR, `${id}.jpg`);
  const png = join(STORIES_DIR, `${id}.depart.png`);
  state.files.push(png, mp4, jpg);

  // 1. L'aplat de départ, par ffmpeg : une image, la couleur du fond, la taille
  //    du film. `transparent` n'existe pas pour une image de départ : le modèle
  //    a besoin d'une toile, et c'est la crème qui sert de neutre (jamais le noir).
  const fond = /^#[0-9a-fA-F]{6}$/.test(String(job.fond || '')) ? job.fond : '#F5EFE4';
  await runFfmpeg(['-hide_banner', '-loglevel', 'error', '-y', '-f', 'lavfi',
    '-i', `color=c=${fond}:s=${job.w}x${job.h}`, '-frames:v', '1', png], state).done;
  if (!existsSync(png) || statSync(png).size === 0) throw new StoryError(500, 'l’image de départ n’a pas été faite');

  // 2. Le dépôt, la demande, l'attente. L'état du lot remonte dans la ligne du
  //    rendu : sans cela l'écran ne montrerait rien pendant une à deux minutes.
  let url;
  try {
    const depart = await hfDeposer(readFileSync(png), 'image/png');
    const jobSet = await hfGenerer(job.endpoint || HF_ENDPOINT_DEFAUT, {
      model: job.modele || 'dop-lite',
      prompt: job.consigne,
      input_images: [{ type: 'image_url', image_url: depart }],
      enhance_prompt: false,   // la consigne est écrite par la régie : on n'y touche pas
    });
    setRow(id, { error: '' });
    const lien = await hfAttendre(jobSet, {
      timeout: Math.max(120000, timeoutS() * 1000 - 60000),
      onTick: (etats) => { if (!state.aborted) setRow(id, { status: 'rendu', error: '' }); void etats; },
    });
    writeFileSync(mp4, await hfTelecharger(lien));
  } catch (e) {
    // Une erreur de Higgsfield se dit telle quelle : c'est elle qui est utile
    // (clé, crédits, motif écarté), et elle ne porte jamais la clé.
    if (e instanceof HfError) throw new StoryError(e.status, e.message);
    throw e;
  }
  try { unlinkSync(png); } catch { /* déjà parti */ }

  // Le fichier est arrivé : reste à savoir s'il se LIT. Un MP4 tronqué garde sa
  // boîte « ftyp » et passe le contrôle du téléchargement ; sans cette vérification
  // l'erreur ne sortirait qu'à l'image de couverture, sous la forme d'une ligne de
  // ffmpeg (« Nothing was written into output file ») que personne ne peut lire.
  const lisible = await runFfmpeg(['-hide_banner', '-loglevel', 'error', '-i', mp4, '-frames:v', '1', '-f', 'null', '-'], state)
    .done.then(() => true, () => false);
  if (!lisible) throw new StoryError(502, 'le film rendu par Higgsfield ne se lit pas (fichier incomplet ou abîmé) : relancez la génération');

  return finishVideo(id, { ...job, posterAt: Math.min(1, (job.duration || 4) / 2) }, state, mp4, jpg);
}

/**
 * Un décor à générer. La consigne arrive écrite (`minifilm.js`), avec sa clause.
 * Même table, mêmes fichiers, même suivi que les stories : « Verser dans la
 * médiathèque » marche sans rien savoir d'où vient le film.
 */
export function startDecorRender({ consigne, duree, fond, largeur, hauteur, modele, endpoint }) {
  const texte = String(consigne || '').trim();
  if (texte.length < 20) throw new StoryError(422, 'consigne attendue (écrite par la régie)');
  if (!hfPret()) throw new StoryError(503, 'aucune clé Higgsfield sur ce serveur : la génération reste fermée');
  const { w, h } = taille(largeur, hauteur);
  const d = Math.min(10, Math.max(2, Math.round(Number(duree) || 4)));
  const id = randomBytes(12).toString('hex');
  const at = nowIso();
  getDb().prepare('INSERT INTO mar_sig_story_render(id, film_id, store_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
    .run(id, 'decor', '', 'attente', at, at);
  queue.push({ id, job: { kind: 'decor', consigne: texte, duration: d, fond, w, h, modele, endpoint, leger: true } });
  pump();

  return { id };
}

// Les aperçus : quelques instants du film, en JPEG réduit, rendus tout de suite
// (ni ffmpeg, ni file d'attente, ni fichier gardé). C'est ce que Troop regarde
// avant de faire rendre le film. Un seul à la fois, pour n'ouvrir au plus qu'un
// Chromium de plus que celui de la file.
let apercusEnCours = Promise.resolve();
export function renderScenesApercus({ scenes, instants, largeur }) {
  const suite = apercusEnCours.then(() => apercusUn({ scenes, instants, largeur }), () => apercusUn({ scenes, instants, largeur }));
  apercusEnCours = suite.then(() => {}, () => {});
  return suite;
}

async function apercusUn({ scenes, instants, largeur }) {
  const { scenes: sc, duration } = traitScenes(scenes);
  // Par défaut, UN INSTANT PAR SCÈNE, aux trois quarts de chacune (tout est entré
  // en scène, rien n'est encore sorti) : sur un film à plusieurs scènes, trois
  // instants pris sur la durée totale en sautaient. Une scène seule : début,
  // milieu, fin, pour voir le trait se dessiner.
  let defaut;
  if (sc.length > 1) {
    let t0 = 0;
    defaut = sc.slice(0, 5).map((x) => { const t = t0 + x.dur * 0.75; t0 += x.dur; return t; });
  } else {
    defaut = [0.35, duration / 2, Math.max(0, duration - 0.2)];
  }
  const ts = (Array.isArray(instants) && instants.length ? instants : defaut)
    .slice(0, 5).map((t) => Math.min(duration, Math.max(0, Number(t) || 0)));
  const large = Math.min(1080, Math.max(120, Math.round(Number(largeur) || 540)));
  let browser = null;
  try {
    browser = await launchChromium();
    const page = await browser.newPage({ viewport: { width: STORY_W, height: STORY_H }, deviceScaleFactor: 1 });
    const base = hooks.selfBase ? hooks.selfBase() : 'http://127.0.0.1:8080';
    const res = await page.goto(`${base}/render-story.html?apercus=1`, { waitUntil: 'load', timeout: 30000 })
      .catch((e) => { throw new StoryError(500, `page de rendu injoignable : ${String(e.message || e).split('\n')[0]}`); });
    if (!res || !res.ok()) throw new StoryError(500, `page de rendu injoignable (HTTP ${res ? res.status() : '?'})`);
    const setup = await page.evaluate((j) => window.__setup(j), { scenes: sc, items: [], w: STORY_W, h: STORY_H });
    if (setup.missing && setup.missing.length) throw new StoryError(422, `média absent : ${setup.missing.join(', ')}`);
    const apercus = [];
    for (const t of ts) {
      const image = await page.evaluate((a) => window.__apercu(a[0], a[1]), [t, large]);
      apercus.push({ t: Math.round(t * 100) / 100, image });
    }
    await page.close().catch(() => {});
    return { duree: Math.round(duration * 100) / 100, largeur: large, apercus };
  } finally {
    if (browser) await browser.close().catch(() => {});
  }
}

export function storyRender(id) {
  const r = getDb().prepare('SELECT * FROM mar_sig_story_render WHERE id = ?').get(String(id));
  if (!r) return null;
  return {
    id: r.id, filmId: r.film_id, storeId: r.store_id, status: r.status,
    ...(r.url ? { url: r.url } : {}), ...(r.url_leger ? { urlLeger: r.url_leger } : {}), ...(r.apercu ? { apercu: r.apercu } : {}), ...(r.error ? { error: r.error } : {}),
    createdAt: r.created_at, updatedAt: r.updated_at,
  };
}

function pump() {
  if (running || !queue.length) return;
  const next = queue.shift();
  running = next.id;
  renderOne(next).finally(() => { running = null; pump(); });
}

// ---------------------------------------------------------------------------
// Un rendu.
async function renderOne({ id, job }) {
  setRow(id, { status: 'rendu' });
  const state = { browser: null, ffmpeg: null, aborted: false, files: [] };
  let timer = null;
  try {
    const limit = timeoutS();
    const out = await Promise.race([
      job.kind === 'svg' ? renderSvg(id, job, state)
        : job.kind === 'decor' ? renderDecor(id, job, state)
          : (job.kind === 'coupe' || job.kind === 'montage') ? renderCut(id, job, state)
            : renderFilm(id, job, state),
      new Promise((_, reject) => { timer = setTimeout(() => reject(new StoryError(500, `le rendu a dépassé ${limit} s : rien n’est rangé`)), limit * 1000); }),
    ]);
    setRow(id, { status: 'pret', url: out.url, apercu: out.apercu, url_leger: out.urlLeger || '', error: '' });
  } catch (e) {
    state.aborted = true;
    setRow(id, { status: 'erreur', error: String((e && e.message) || e).slice(0, 500) });
    for (const f of state.files) { try { unlinkSync(f); } catch { /* déjà parti */ } }
  } finally {
    clearTimeout(timer);
    if (state.ffmpeg && state.ffmpeg.exitCode == null) { try { state.ffmpeg.kill('SIGKILL'); } catch { /* fini */ } }
    if (state.browser) await state.browser.close().catch(() => {});
  }
}

// ffmpeg présent ? (ENOENT → phrase claire)
function checkFfmpeg() {
  return new Promise((resolve, reject) => {
    let p;
    try { p = spawn(ffmpegBin(), ['-hide_banner', '-version'], { stdio: 'ignore' }); } catch { reject(new StoryError(500, 'ffmpeg absent du serveur')); return; }
    p.on('error', () => reject(new StoryError(500, 'ffmpeg absent du serveur')));
    p.on('exit', (code) => (code === 0 ? resolve() : reject(new StoryError(500, `ffmpeg inutilisable sur le serveur (code ${code})`))));
  });
}

async function launchChromium() {
  let chromium;
  try { ({ chromium } = await import('playwright-core')); } catch { throw new StoryError(500, 'Chromium absent du serveur (paquet playwright-core non installé)'); }
  const executablePath = process.env.SIG_CHROMIUM_PATH || undefined;
  if (executablePath && !existsSync(executablePath)) throw new StoryError(500, `Chromium absent du serveur (SIG_CHROMIUM_PATH : ${executablePath} introuvable)`);
  try {
    return await chromium.launch({ executablePath, headless: true, args: ['--disable-dev-shm-usage', '--force-color-profile=srgb'] });
  } catch (e) {
    const msg = String((e && e.message) || e);
    if (/Executable doesn't exist|ENOENT|no such file/i.test(msg)) throw new StoryError(500, 'Chromium absent du serveur (npx playwright-core install chromium, ou SIG_CHROMIUM_PATH)');
    throw new StoryError(500, `Chromium ne démarre pas : ${msg.split('\n')[0].slice(0, 200)}`);
  }
}

function runFfmpeg(args, state, stdinFrames = false) {
  const p = spawn(ffmpegBin(), args, { stdio: [stdinFrames ? 'pipe' : 'ignore', 'ignore', 'pipe'] });
  state.ffmpeg = p;
  let err = '';
  p.stderr.on('data', (d) => { err = (err + d.toString()).slice(-2000); });
  const done = new Promise((resolve, reject) => {
    p.on('error', (e) => reject(new StoryError(500, e.code === 'ENOENT' ? 'ffmpeg absent du serveur' : `ffmpeg : ${e.message}`)));
    p.on('exit', (code, sig) => (code === 0 ? resolve() : reject(new StoryError(500, `ffmpeg s’est arrêté (${sig || `code ${code}`}) : ${err.trim().split('\n').pop() || 'sans message'}`))));
  });
  if (stdinFrames) p.stdin.on('error', () => { /* ffmpeg tombé : dit par « exit » */ });
  return { p, done };
}

const writeFrame = (p, buf) => new Promise((resolve, reject) => {
  if (!p.stdin.writable) { reject(new StoryError(500, 'ffmpeg a fermé son entrée avant la fin du film')); return; }
  if (p.stdin.write(buf)) resolve();
  else p.stdin.once('drain', resolve);
});

async function renderFilm(id, job, state) {
  if (!job.scenes.length || !(job.duration > 0)) throw new StoryError(422, 'ce film n’a pas de scènes : il ne peut pas devenir une story');
  await checkFfmpeg();
  state.browser = await launchChromium();
  const page = await state.browser.newPage({ viewport: { width: STORY_W, height: STORY_H }, deviceScaleFactor: 1 });
  const base = hooks.selfBase ? hooks.selfBase() : 'http://127.0.0.1:8080';
  const res = await page.goto(`${base}/render-story.html?job=${id}`, { waitUntil: 'load', timeout: 30000 }).catch((e) => { throw new StoryError(500, `page de rendu injoignable : ${String(e.message || e).split('\n')[0]}`); });
  if (!res || !res.ok()) throw new StoryError(500, `page de rendu injoignable (HTTP ${res ? res.status() : '?'})`);
  const setup = await page.evaluate((j) => window.__setup(j), { scenes: job.scenes, items: job.items, w: STORY_W, h: STORY_H });
  if (setup.missing && setup.missing.length) throw new StoryError(422, `média absent : ${setup.missing.join(', ')}`);

  return encodeFrames(id, job, state, async (t) => Buffer.from(await page.evaluate((x) => window.__draw(x), t), 'base64'),
    () => page.close().catch(() => {}));
}

// Les images 0 … durée × 30 (frame(t) rend un PNG) → MP4 H.264, puis l'image d'aperçu ; rangés dans STORIES_DIR (ou S3).
async function encodeFrames(id, job, state, frame, closePage) {
  mkdirSync(STORIES_DIR, { recursive: true });
  const mp4 = join(STORIES_DIR, `${id}.mp4`);
  const jpg = join(STORIES_DIR, `${id}.jpg`);
  const tmp = join(STORIES_DIR, `${id}.part.mp4`);
  state.files.push(tmp, mp4, jpg);
  const frames = Math.round(job.duration * STORY_FPS);
  // Le FOND DE FILM (01/01/2027, §9.2 : « le film glisse SOUS le SVG animé ») : un
  // film déposé en source passe dessous, les images de Chromium par-dessus avec leur
  // transparence. Le film est bouclé et recadré au format du post — jamais déformé —
  // et c'est la fin des images qui arrête le rendu, pas la fin du film.
  const fond = job.fond ? sourceFile(job.fond) : null;
  // Le film COUVRE le cadre (agrandi puis rogné), il n'est jamais bordé : un fond de
  // post n'a pas de bandes. C'est l'inverse d'un mini-film, où rien n'est perdu.
  const couvre = `scale=${job.w}:${job.h}:force_original_aspect_ratio=increase,crop=${job.w}:${job.h}`;
  const entrees = fond
    ? ['-stream_loop', '-1', '-i', fond, '-f', 'image2pipe', '-framerate', String(STORY_FPS), '-i', '-',
       '-filter_complex', `[0:v]${couvre},fps=${STORY_FPS},setsar=1[bg];[bg][1:v]overlay=shortest=1,format=yuv420p[v]`,
       '-map', '[v]', '-an']
    : ['-f', 'image2pipe', '-framerate', String(STORY_FPS), '-i', '-', '-pix_fmt', 'yuv420p'];
  // Débit plafonné à 4 Mbit/s : 60 s (le maximum d'une story) font 30 Mo au plus, sous les 40 Mo qu'accepte la
  // médiathèque de TF Buddy, où le Social verse la story (18/12/2026).
  const enc = runFfmpeg(['-hide_banner', '-loglevel', 'error', '-y', ...entrees,
    '-c:v', 'libx264', '-preset', 'fast', '-crf', '20', '-maxrate', '4M', '-bufsize', '8M', '-r', String(STORY_FPS), '-movflags', '+faststart', '-f', 'mp4', tmp], state, true);
  for (let i = 0; i < frames; i++) {
    if (state.aborted) throw new StoryError(500, 'rendu interrompu');
    await writeFrame(enc.p, await frame(i / STORY_FPS));
  }
  enc.p.stdin.end();
  await enc.done;
  if (!existsSync(tmp) || statSync(tmp).size === 0) throw new StoryError(500, 'ffmpeg n’a rien écrit');
  renameSync(tmp, mp4);
  await closePage();
  return finishVideo(id, job, state, mp4, jpg);
}

// Ce qui suit un MP4 écrit, d'où qu'il vienne (images de Chromium, coupe ou
// montage) : la version légère, l'image de couverture, et le rangement.
async function finishVideo(id, job, state, mp4, jpg) {
  // La VERSION LÉGÈRE (01/01/2027, règle de Sam pour Facebook : un fichier par film,
  // 720 × 1280 H.264 Main 3.1, piste AAC 44,1 kHz — une vidéo muette sans piste son
  // passe mal sur la Page). Rendue pour les films au trait seulement ; son absence
  // n'empêche jamais le rendu principal, déjà écrit.
  let leger = '';
  if (job.leger) {
    const lg = join(STORIES_DIR, `${id}-leger.mp4`);
    const tl = join(STORIES_DIR, `${id}.part-leger.mp4`);
    state.files.push(tl, lg);
    try {
      await runFfmpeg(['-hide_banner', '-loglevel', 'error', '-y', '-i', mp4, '-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=stereo',
        '-vf', `scale=${legerTaille(job)}`, '-c:v', 'libx264', '-profile:v', 'main', '-level', '3.1', '-preset', 'fast', '-crf', '24',
        '-maxrate', '1500k', '-bufsize', '3M', '-pix_fmt', 'yuv420p', '-r', String(STORY_FPS),
        '-c:a', 'aac', '-b:a', '96k', '-ar', '44100', '-shortest', '-movflags', '+faststart', tl], state).done;
      if (existsSync(tl) && statSync(tl).size > 0) { renameSync(tl, lg); leger = lg; }
    } catch (e) { leger = ''; console.error('version légère non rendue :', String((e && e.message) || e)); }
  }
  // L'image de la story : celle de la 2e seconde (le milieu pour un film plus court).
  const at = job.posterAt ?? Math.min(2, job.duration / 2);
  await runFfmpeg(['-hide_banner', '-loglevel', 'error', '-y', '-ss', at.toFixed(3), '-i', mp4, '-frames:v', '1', '-q:v', '3', jpg], state).done;

  if (s3Configured()) {
    const c = s3Config();
    const put = async (file, key, type) => {
      await putObject(c, key, readFileSync(file), { contentType: type, acl: 'public-read' }).catch((e) => { throw new StoryError(502, String(e.message || e)); });
      const t = s3Target(c, key);
      return `${t.protocol}//${t.host}${t.path}`;
    };
    const url = await put(mp4, `stories/${id}.mp4`, 'video/mp4');
    const apercu = await put(jpg, `stories/${id}.jpg`, 'image/jpeg');
    let urlLeger = '';
    if (leger) { try { urlLeger = await put(leger, `stories/${id}-leger.mp4`, 'video/mp4'); } catch { urlLeger = ''; } }
    for (const f of [mp4, jpg, ...(leger ? [leger] : [])]) { try { unlinkSync(f); } catch { /* rien */ } }
    return { url, apercu, urlLeger };
  }
  const bp = hooks.basePath ? hooks.basePath() : '';
  return { url: `${bp}/stories/${id}.mp4`, apercu: `${bp}/stories/${id}.jpg`, urlLeger: leger ? `${bp}/stories/${id}-leger.mp4` : '' };
}

// Le SVG animé : posé tel quel dans une page vierge, ses animations arrêtées puis
// calées sur l'instant de chaque image (currentTime) ; capture PNG → ffmpeg.
async function renderSvg(id, job, state) {
  await checkFfmpeg();
  state.browser = await launchChromium();
  const page = await state.browser.newPage({ viewport: { width: job.w, height: job.h }, deviceScaleFactor: 1 });
  // Sans film dessous, le blanc sert de fond ; avec, la page est transparente et
  // c'est ffmpeg qui pose les images sur le film.
  const css = `html,body{margin:0;padding:0;background:${job.fond ? 'transparent' : '#fff'};overflow:hidden}body>svg{display:block;width:${job.w}px;height:${job.h}px}`;
  await page.setContent(`<!doctype html><html><head><meta charset="utf-8"><style>${css}</style></head><body>${job.svg}</body></html>`, { waitUntil: 'load', timeout: 30000 })
    .catch((e) => { throw new StoryError(422, `dessin illisible : ${String(e.message || e).split('\n')[0].slice(0, 200)}`); });
  const ok = await page.evaluate(async () => {
    await document.fonts.ready;
    for (const a of document.getAnimations()) a.pause();
    return !!document.querySelector('body > svg');
  });
  if (!ok) throw new StoryError(422, 'dessin illisible : aucun <svg> dans la page');
  return encodeFrames(id, job, state, async (t) => {
    await page.evaluate((ms) => new Promise((resolve) => {
      for (const a of document.getAnimations()) a.currentTime = ms;
      requestAnimationFrame(() => requestAnimationFrame(resolve));
    }), t * 1000);
    return page.screenshot({ type: 'png', omitBackground: !!job.fond, clip: { x: 0, y: 0, width: job.w, height: job.h } });
  }, () => page.close().catch(() => {}));
}

// /stories/<id>.mp4 ou .jpg servis par la régie (sans stockage S3) : chemin du
// fichier, ou null.
export function storyFile(pathname) {
  // « -leger » : la version 720 × 1280 d'un film au trait, rangée à côté du MP4.
  const m = /^\/stories\/([a-f0-9]{24})(-leger)?\.(mp4|jpg)$/.exec(pathname);
  if (!m) return null;
  if (m[2] && m[3] !== 'mp4') return null;
  const f = join(STORIES_DIR, `${m[1]}${m[2] || ''}.${m[3]}`);
  return existsSync(f) ? f : null;
}
