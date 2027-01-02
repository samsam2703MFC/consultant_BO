// Rend un film au trait image par image, puis MP4 H.264 — la méthode de la régie
// (signage/server/story-render.js) : un Chromium sans écran rejoue la scène à chaque
// instant (window.seek), jamais en temps réel, donc le même film à chaque rendu.
//
//   node rendre.cjs <page.html> <largeur> <hauteur> <sortie.mp4> [apercu.png:seconde]
const { chromium } = require('playwright');
const { spawn } = require('child_process');

const [, , page, LW, LH, sortie, apercus] = process.argv;
const W = +LW, H = +LH;
const BASE = process.env.BASE || 'http://127.0.0.1:8899';

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: W, height: H }, deviceScaleFactor: 1 });
  await p.goto(`${BASE}/${page}`, { waitUntil: 'networkidle' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(400);

  const { duree, fps } = await p.evaluate(() => ({ duree: window.DUREE, fps: window.FPS }));
  const n = Math.round(duree * fps);
  const el = await p.$('#scene');

  // Les aperçus demandés : "fichier.png:2.4,autre.png:6.1"
  const shots = (apercus || '').split(',').filter(Boolean).map((s) => {
    const i = s.lastIndexOf(':');
    return { f: s.slice(0, i), t: +s.slice(i + 1) };
  });

  const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error',
    '-f', 'image2pipe', '-framerate', String(fps), '-i', '-',
    '-vf', `scale=${W}:${H}:flags=lanczos,format=yuv420p`,
    '-c:v', 'libx264', '-profile:v', 'main', '-level', '3.1', '-preset', 'slow', '-crf', '21',
    '-r', String(fps), '-movflags', '+faststart', sortie], { stdio: ['pipe', 'inherit', 'inherit'] });

  for (let i = 0; i < n; i++) {
    const t = i / fps;
    await p.evaluate((t) => window.seek(t), t);
    await p.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
    const img = await el.screenshot({ type: 'png' });
    for (const s of shots) {
      if (Math.abs(t - s.t) < 0.5 / fps) await el.screenshot({ path: s.f, type: 'png' });
    }
    if (!ff.stdin.write(img)) await new Promise((r) => ff.stdin.once('drain', r));
  }
  ff.stdin.end();
  await new Promise((r) => ff.on('close', r));
  await b.close();
  console.log(sortie, n, 'images', `${W}×${H}`, `${duree}s`);
})();
