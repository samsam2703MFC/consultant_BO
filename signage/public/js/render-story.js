// Rendu d'une story, image par image (page public/render-story.html, ouverte
// par server/story-render.js dans un Chromium sans écran).
//   window.__setup({ scenes, items, w, h }) → { ok, duration, missing: [...] }
//     charge les polices et les médias des scènes ; un média qui ne se charge
//     pas est rendu dans « missing » (le rendu s'arrête, rien n'est inventé).
//   window.__draw(t) → l'image de l'instant t (s) du film, PNG en base64.
// Rien ne joue en temps réel : un calque vidéo est arrêté puis calé sur
// l'instant de la scène (currentTime, attente de « seeked ») avant chaque image.
import { drawScene, sceneAt, scenesDuration, preloadScenes, ensureSceneFonts, mediaEl, SCENE_FONTS } from './scenes.js';

const cv = document.getElementById('story');
const ctx = cv.getContext('2d');
let JOB = null;

const ready = (el) => !!el && (el.tagName === 'VIDEO' ? el.readyState >= 2 && el.videoWidth > 0 : el.complete && el.naturalWidth > 0);
// Les calques qui portent un fichier : la photo, et le trait (son dessin sert de masque).
const photos = (scenes) => scenes.flatMap((s) => s.layers.filter((l) => (l.kind === 'photo' || l.kind === 'trait') && l.src));

window.__ready = true;
window.__setup = async (job) => {
  JOB = { items: [], w: 1080, h: 1920, ...job };
  cv.width = JOB.w; cv.height = JOB.h;
  // Chaque police avec les caractères qu'elle écrit (accents compris) : la mise
  // en page ne doit jamais être mesurée avec une police de secours.
  const loads = [];
  for (const s of JOB.scenes) {
    for (const l of s.layers) {
      if (l.kind !== 'text' && l.kind !== 'price') continue;
      const f = SCENE_FONTS[l.font] || SCENE_FONTS.hand;
      const txt = `${l.text || ''}${l.promo || ''}0123456789,€ ·`;
      loads.push(document.fonts.load(`${f.weight} 64px ${f.family}`, f.upper ? txt.toUpperCase() : txt).catch(() => null));
      loads.push(document.fonts.load(`400 64px 'Gotham'`, txt).catch(() => null));
    }
  }
  await Promise.all(loads);
  await ensureSceneFonts();
  await preloadScenes(JOB.scenes);
  const missing = [];
  for (const l of photos(JOB.scenes)) {
    const el = mediaEl(l.src, l.mediaKind);
    if (!ready(el)) { if (!missing.includes(l.src)) missing.push(l.src); continue; }
    if (el.tagName === 'VIDEO') { el.pause(); el.loop = false; }
  }
  await document.fonts.ready;
  return { ok: !missing.length, duration: scenesDuration(JOB.scenes), missing };
};

const seek = (el, t) => new Promise((resolve) => {
  if (Math.abs(el.currentTime - t) < 0.0005 && el.readyState >= 2) { resolve(); return; }
  const done = () => { clearTimeout(timer); resolve(); };
  const timer = setTimeout(done, 5000);
  el.addEventListener('seeked', done, { once: true });
  el.currentTime = t;
});

// L'aperçu d'un instant : la même image, réduite, en JPEG — ce que Troop regarde
// avant de faire rendre le film (trooper/src/film.php, outil « essayer_film »).
// Sans ffmpeg : le navigateur encode lui-même.
window.__apercu = async (t, large) => {
  await window.__draw(t);
  const w = Math.max(120, Math.min(cv.width, Math.round(large || 540)));
  const h = Math.round((w * cv.height) / cv.width);
  const c = document.createElement('canvas');
  c.width = w; c.height = h;
  c.getContext('2d').drawImage(cv, 0, 0, w, h);
  return c.toDataURL('image/jpeg', 0.72).slice('data:image/jpeg;base64,'.length);
};

window.__draw = async (t) => {
  const { scene, lt } = sceneAt(JOB.scenes, t);
  for (const l of scene ? scene.layers : []) {
    if (l.kind !== 'photo' || l.mediaKind !== 'video') continue;
    const el = mediaEl(l.src, 'video');
    if (!el) continue;
    if (!el.paused) el.pause();
    const d = el.duration;
    // Sur les écrans la vidéo tourne en boucle : même instant ici.
    const target = Number.isFinite(d) && d > 0 ? Math.min(lt % d, Math.max(0, d - 0.001)) : lt;
    await seek(el, target);
  }
  ctx.clearRect(0, 0, cv.width, cv.height);
  drawScene(ctx, scene, lt, { x: 0, y: 0, w: cv.width, h: cv.height, portrait: true, items: JOB.items });
  return cv.toDataURL('image/png').slice('data:image/png;base64,'.length);
};
