// Rend un film Feest image par image (protocole de recherche du lecteur Claude Design), puis MP4 H.264 30 i/s.
const { chromium } = require('playwright')
const { spawn } = require('child_process')
const [,, nom, rw, rh, sortie, vw, vh] = process.argv
const W = +rw, H = +rh, FPS = 30
const url = 'http://127.0.0.1:8811/' + encodeURIComponent(nom) + '.dc.html'
async function ouvrir(b, dsf) {
  const p = await b.newPage({ viewport: { width: +vw, height: +vh }, deviceScaleFactor: dsf })
  await p.goto(url, { waitUntil: 'networkidle' })
  await p.waitForSelector('[data-om-sync-seek]')
  await p.waitForTimeout(1500)
  return p
}
const scene = (p) => p.evaluate(([W, H]) => {
  let best = null
  for (const el of document.querySelectorAll('div')) {
    const r = el.getBoundingClientRect()
    if (r.width < 200) continue
    if (Math.abs(r.width / r.height - W / H) < 0.01 && (!best || r.width > best.width)) best = { x: r.x, y: r.y, width: r.width, height: r.height }
  }
  const d = [...document.querySelectorAll('*')].map(e => e.textContent).join(' ').match(/(\d+[.,]\d+)\s*s\b/)
  return best
}, [W, H])
;(async () => {
  const b = await chromium.launch()
  let p = await ouvrir(b, 1)
  const box1 = await scene(p)
  await p.close()
  p = await ouvrir(b, W / box1.width)
  const box = await scene(p)
  const duree = +(process.env.DUREE || 7.5)
  const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-',
    '-vf', `scale=${W}:${H}:flags=lanczos,format=yuv420p`, '-c:v', 'libx264', '-preset', 'slow', '-crf', '20',
    '-r', String(FPS), '-movflags', '+faststart', sortie], { stdio: ['pipe', 'inherit', 'inherit'] })
  const n = Math.round(duree * FPS)
  for (let i = 0; i < n; i++) {
    await p.evaluate((t) => {
      const el = document.querySelector('[data-om-sync-seek]')
      el.dispatchEvent(new CustomEvent('data-om-seek-to-time-frame', { detail: { time: t, sync: true } }))
    }, i / FPS)
    await p.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))))
    const img = await p.screenshot({ clip: box, type: 'png' })
    if (!ff.stdin.write(img)) await new Promise(r => ff.stdin.once('drain', r))
  }
  ff.stdin.end()
  await new Promise(r => ff.on('close', r))
  await b.close()
  console.log(sortie, n, 'images', box)
})()
