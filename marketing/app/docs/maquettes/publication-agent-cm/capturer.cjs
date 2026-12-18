// Maquette « Publication Facebook et Instagram par l'agent Community manager » (18/12/2026, spec de Sam du même jour).
// Rien n'est codé.
//
// L'AVANT est fait des écrans réels, servis en local sur une base de test vide (MariaDB, migrations du module) :
//   - le Marketing : `npx vite` (5173) dans marketing/app, son API (php -S 127.0.0.1:8000 -t api/public, MAR_DEV_AUTH=1,
//     MAR_DEV_USER_ID=1) et l'API Social (php -S 127.0.0.1:8090 -t public dans api/social, SOCIAL_SANS_CONNEXION=1),
//     relayée ici sous /marketing/social ;
//   - la régie : `node server/index.js` dans signage/ (8080, base SQLite neuve, compte admin par défaut).
// L'APRÈS pose dans ces mêmes pages (même rail, même en-tête) le panneau du community manager, dessiné d'après les
// écrans 1j, 1k et 1i du projet Claude Design « Trooper : assistant IA mobile » (réponses rapides en rectangles aux
// coins arrondis, pas en pilules), et la story tirée du projet « Écrans LED Promotions Néerlandaises » (img/feest-*).
//
//   node capturer.cjs avant | apres | planche | tout      (SEUL=a3-validation pour un écran)
//   node capturer.cjs anime : a3-validation.mp4 et a6-suivi.mp4, les films qui tournent (img/*.mp4, refaits par
//   node rendre-film.cjs "<film>" <largeur> <hauteur> <sortie.mp4> <fenêtre l> <fenêtre h> depuis le projet Claude Design servi en local)
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')

const ICI = __dirname
const MKT = 'http://127.0.0.1:5173/'
const REGIE = 'http://127.0.0.1:8080/'
const MODE = process.argv[2] || 'tout'
const SEUL = process.env.SEUL || ''
const data = (f) => 'data:image/' + (f.endsWith('.svg') ? 'svg+xml' : 'jpeg') + ';base64,' + fs.readFileSync(path.join(ICI, 'img', f)).toString('base64')
const PORTRAIT = data('cm-H3-neutre.svg')
const ECRAN = data('feest-ecran-640x384.jpg')
const STORY = data('feest-story-1080x1920.jpg')
const STORY1 = data('feest-story-1080x1920-scene1.jpg')
// Mode « anime » : les films eux-mêmes (MP4 rendus par rendre-film.cjs) à la place des images fixes.
const ANIME = MODE === 'anime'
const vid = (f) => 'data:video/mp4;base64,' + fs.readFileSync(path.join(ICI, 'img', f)).toString('base64')
const media = (img, mp4) => ANIME ? `<video src="${vid(mp4)}" muted playsinline preload="auto"></video>` : `<img src="${img}">`

async function relaisSocial(p) {
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search, {
      method: r.request().method(), headers: { 'content-type': 'application/json' }, body: r.request().postData() || undefined,
    })
    await r.fulfill({ status: res.status, headers: { 'content-type': res.headers.get('content-type') || 'application/json' }, body: Buffer.from(await res.arrayBuffer()) })
  })
}

async function page(b) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: ANIME ? 4 / 3 : 2 })
  await relaisSocial(p)
  return p
}
async function marketing(p, quoi) {
  if (quoi === 'calendar') {
    await p.goto(MKT, { waitUntil: 'networkidle' })
    await p.getByText('Calendrier marketing', { exact: true }).click()
  } else if (quoi === 'builder') {
    await p.goto(MKT + '?nouvelle=1', { waitUntil: 'networkidle' })
    await p.getByText('Fêtes (Noël, Épiphanie…)').click()
    await p.locator('input').first().fill('Fêtes de fin d’année 2026')
  } else {
    await p.goto(MKT + '?ecran=' + quoi, { waitUntil: 'networkidle' })
  }
  await p.waitForTimeout(1800)
}
async function regie(p) {
  await p.goto(REGIE, { waitUntil: 'networkidle' })
  const champs = p.locator('input')
  if ((await champs.count()) >= 2) {
    await champs.nth(0).fill('admin'); await champs.nth(1).fill('signage'); await p.keyboard.press('Enter')
  }
  await p.waitForTimeout(2500)
}

// L'éditeur de film de la régie (assistant vidéo, étape 6), ouvert en « vidéo libre » sur deux scènes reprises du film
// Feest 04 (textes et photo du projet Claude Design). L'étape est atteinte en posant l'état de l'assistant (la base locale
// n'a pas de catalogue). window.__mqSeek(t) cale l'aperçu à l'instant t du film (mode « anime »).
async function editeur(p, story) {
  await p.route('**/media/praline.png', (r) => r.fulfill({ body: fs.readFileSync(path.join(ICI, 'img', 'praline.png')), contentType: 'image/png' }))
  await regie(p)
  await p.getByText('Assistant vidéo de campagne').first().click(); await p.waitForTimeout(2500)
  await p.getByRole('button', { name: 'Choisir' }).first().click(); await p.waitForTimeout(800)
  await p.evaluate(() => {
    const host = [...document.querySelectorAll('*')].find((e) => e.__k)
    let app = null; const walk = (v) => { if (!v || app) return; if (v.__c && v.__c.state && 'cw' in v.__c.state) app = v.__c; (v.__k || []).forEach(walk) }
    walk(host.__k)
    const t = (id, text, font, size, color, b, inn, start, inDur) => ({ id, kind: 'text', text, font, size, color, box: { ...b }, boxP: b, anim: { in: inn, start, inDur } })
    const ph = (id, y, scale) => ({ id, kind: 'photo', src: 'media/praline.png', name: 'praline.png', fit: 'contain', motion: 'kenburns', x: 50, y, scale, p: { x: 50, y, scale }, anim: { in: 'fade', start: 0, inDur: 0.6 } })
    const scenes = [
      { id: 's1', dur: 2.2, layers: [ph('p1', 52, 78), t('t1', 'Kerststronk', 'title', 120, '#8E1B2E', { x: 6, y: 20, w: 88, h: 10 }, 'type', 0.2, 1)] },
      { id: 's2', dur: 5.3, layers: [ph('p2', 33, 70), t('t2', 'Praliné & Hazelnoot', 'title', 110, '#1C1A17', { x: 6, y: 52, w: 88, h: 14 }, 'fade', 0.3, 0.6),
        t('t3', '24,90 €', 'title', 150, '#8E1B2E', { x: 6, y: 64, w: 88, h: 9 }, 'slideUp', 0.9, 0.7), t('t4', '4 à 6 personen', 'gotham', 40, '#1C1A17', { x: 6, y: 73, w: 88, h: 4 }, 'fade', 1.4, 0.6)] },
    ]
    app.setState((s) => ({ cw: { ...s.cw, screen: 3, orient: 'portrait', scenes, sceneIdx: 1, layerId: '', playT: 3, playing: false } }))
    window.__mqSeek = (x) => { const i = x < 2.2 ? 0 : 1; app.setState((s) => ({ cw: { ...s.cw, sceneIdx: i, playT: i ? x - 2.2 : x, playing: false } })) }
  })
  await p.waitForTimeout(2000)
  if (story) await p.addStyleTag({ content: CSS })
  if (story) await p.evaluate(() => {
    // le format « Story » à côté de Paysage et Portrait : 1080 × 1920, les bandes réservées hachurées
    const seg = [...document.querySelectorAll('.cw-seg')].find((x) => x.textContent.includes('Portrait'))
    if (seg) { seg.querySelectorAll('button').forEach((x) => x.classList.remove('is-on')); const st = seg.lastElementChild.cloneNode(true); st.textContent = 'Story'; st.classList.add('is-on'); seg.appendChild(st) }
    const lire = [...document.querySelectorAll('button')].find((x) => /Lire/.test(x.textContent))
    if (lire) { const pub = document.createElement('button'); pub.className = 'btn btn--sm mq-plus'; pub.textContent = 'Publier en story →'; pub.style.marginLeft = '8px'; lire.after(pub) }
    document.querySelectorAll('.cw-card__aside').forEach((x) => { x.textContent = x.textContent.replace('portrait 9:16', 'story 1080 × 1920 · MP4') })
    const cv = document.querySelector('.fe-stage canvas'); if (!cv) return
    const par = cv.parentElement; par.style.position = 'relative'
    const r = cv.getBoundingClientRect(), q = par.getBoundingClientRect(), k = r.height / 1920
    const zone = (top, h, lbl) => { const z = document.createElement('div'); z.className = 'mq-zone'; Object.assign(z.style, { left: (r.left - q.left) + 'px', width: r.width + 'px', top: top + 'px', height: h + 'px' }); z.innerHTML = '<span>' + lbl + '</span>'; par.appendChild(z) }
    zone(r.top - q.top, 250 * k, '250 px · barre du profil')
    zone(r.top - q.top + r.height - 300 * k, 300 * k, '300 px · champ de réponse')
  })
}

// ———————————————————————————————————————— le panneau du community manager ————————————————————————————————————————
const CSS = `
.mq-zone{position:absolute;pointer-events:none;background:repeating-linear-gradient(135deg,rgba(28,26,23,.16) 0 6px,rgba(28,26,23,0) 6px 12px);display:flex;align-items:flex-end;justify-content:flex-end}
.mq-zone span{font:11px system-ui,sans-serif;color:#1c1a17;background:rgba(255,255,255,.85);padding:2px 6px;border-radius:4px;margin:4px}
.mq-avec-panneau #root{margin-right:460px}
.cmp{position:fixed;top:0;right:0;bottom:0;width:460px;background:#fff;border-left:1px solid var(--line,#e6e0d8);
  box-shadow:-12px 0 32px rgba(28,26,23,.10);display:flex;flex-direction:column;z-index:9999;font-size:14px;color:var(--ink,#1c1a17)}
.cmp *{box-sizing:border-box}
.cmp-tete{display:flex;align-items:center;gap:12px;padding:16px 18px;border-bottom:1px solid var(--line,#e6e0d8)}
.cmp-tete img{width:48px;height:48px}
.cmp-tete b{display:block;font-size:16px}.cmp-tete small{display:block;color:var(--muted,#6e675e);font-size:12.5px;margin-top:2px}
.cmp-tete .sp{flex:1}.cmp-tete .et{font-size:12px;color:var(--muted,#6e675e);white-space:nowrap}
.cmp-tete .x{font-size:18px;color:var(--muted,#6e675e);margin-left:6px}
.cmp-connu{padding:10px 18px;border-bottom:1px solid var(--line,#e6e0d8);background:var(--table-head,#FBF9F5);font-size:12.5px;color:var(--muted,#6e675e)}
.cmp-connu b{color:var(--ink,#1c1a17);font-weight:600}
.cmp-fil{flex:1;overflow:hidden;padding:16px 18px;display:flex;flex-direction:column;gap:12px}
.cmp-q{align-self:flex-start;max-width:92%;border:1px solid var(--line,#e6e0d8);background:var(--table-head,#FBF9F5);border-radius:10px;padding:11px 13px;line-height:1.45}
.cmp-ch{display:flex;flex-wrap:wrap;gap:6px;margin-top:9px}
.cmp-b{border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:6px 11px;font-size:13px;background:#fff;color:var(--ink,#1c1a17)}
.cmp-b.on{border-color:var(--accent,#8D1D2C);color:var(--accent,#8D1D2C);background:#FBF5F5}
.cmp-b.off{color:#b9b2a8;border-style:dashed}
.cmp-note{font-size:12px;color:var(--muted,#6e675e);margin-top:8px}
.cmp-r{align-self:flex-end;max-width:80%;background:var(--accent,#8D1D2C);color:#fff;border-radius:10px;padding:8px 12px}
.cmp-go{display:table;margin-top:10px;background:var(--accent,#8D1D2C);color:#fff;border-radius:8px;padding:8px 14px;font-size:13.5px}
.cmp-pied{display:flex;gap:8px;padding:12px 18px;border-top:1px solid var(--line,#e6e0d8)}
.cmp-pied .in{flex:1;border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:9px 12px;color:#9a9188}
.cmp-pied .cmp-b{padding:9px 12px}
.mq-plus{background:var(--accent,#8D1D2C)!important;color:#fff!important;border-color:var(--accent,#8D1D2C)!important}
.mq-sur{outline:2px solid var(--accent,#8D1D2C);outline-offset:2px;border-radius:8px}
/* validation */
.val{position:fixed;inset:0;background:rgba(28,26,23,.35);z-index:9998;display:flex;align-items:center;justify-content:center}
.val *{box-sizing:border-box}
.val-c{width:1260px;background:#fff;border-radius:14px;box-shadow:0 20px 60px rgba(0,0,0,.25);display:grid;grid-template-columns:1fr 380px;overflow:hidden}
.val-g{padding:22px 26px;border-right:1px solid var(--line,#e6e0d8)}
.val-t{display:flex;align-items:center;gap:12px}.val-t img{width:44px;height:44px}.val-t b{font-size:17px;display:block}
.val-t small{display:block;color:var(--muted,#6e675e);font-size:12.5px}
.val-ap{display:flex;align-items:center;gap:22px;margin-top:18px}
.val-ap figure{margin:0;display:grid;gap:6px;justify-items:center;font-size:12px;color:var(--muted,#6e675e)}
.val-ap .e img,.val-ap .e video{width:380px;border-radius:6px;border:1px solid var(--line,#e6e0d8)}
.val-ap .fl{font-size:22px;color:var(--muted,#6e675e)}
.st{position:relative;width:270px;height:480px;border-radius:10px;overflow:hidden;border:1px solid var(--line,#e6e0d8)}
.st img,.st video{width:100%;height:100%;object-fit:cover;display:block}
.st .z{position:absolute;left:0;right:0;background:repeating-linear-gradient(135deg,rgba(28,26,23,.18) 0 6px,rgba(28,26,23,0) 6px 12px)}
.st .h{top:0;height:62.5px}.st .bas{bottom:0;height:75px}
.st-l{display:grid;grid-template-columns:270px auto;gap:8px;align-items:stretch}
.st-c{display:flex;flex-direction:column;justify-content:space-between;white-space:nowrap;font-size:11.5px;color:var(--muted,#6e675e);padding:20px 0 28px}
.val-ok{font-size:12.5px;color:var(--muted,#6e675e);margin-top:14px;line-height:1.5}
.val-d{padding:22px 22px;display:flex;flex-direction:column;gap:0}
.val-d table{width:100%;border-collapse:collapse;font-size:13.5px}
.val-d td{white-space:normal;padding:9px 0;border-bottom:1px solid var(--row-line,rgba(34,34,34,.06));vertical-align:top}
.val-d td:first-child{color:var(--muted,#6e675e);width:92px}
.val-d .sp{flex:1}
.val-btn{display:grid;gap:8px;margin-top:18px}
.val-btn .p{background:var(--accent,#8D1D2C);color:#fff;border-radius:8px;padding:11px;text-align:center;font-size:14px}
.val-btn .d{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.val-btn .s{border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:10px;text-align:center}
.val-pied{font-size:12px;color:var(--muted,#6e675e);margin-top:12px;line-height:1.5}
.rouge{color:var(--accent,#8D1D2C)}
/* publications de la campagne */
.pub{background:#fff;border:1px solid var(--line,#e6e0d8);border-radius:12px;padding:18px 20px}
.pub h3{margin:0;font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted,#6e675e);font-weight:500;display:flex;align-items:center}
.pub h3 .sp{flex:1}
.pub table{width:100%;border-collapse:collapse;margin-top:12px;font-size:13.5px}
.pub th{text-align:left;font-weight:500;color:var(--muted,#6e675e);font-size:12px;padding:8px 6px;background:var(--table-head,#FBF9F5)}
.pub td{white-space:normal;padding:10px 6px;border-bottom:1px solid var(--row-line,rgba(34,34,34,.06))}
.pub .vide{color:var(--muted,#6e675e);font-size:13px;margin-top:12px}
.btn-mq{border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:7px 12px;font-size:13px;background:#fff;color:var(--ink,#1c1a17);letter-spacing:0;text-transform:none}
.btn-mq.p{background:var(--accent,#8D1D2C);border-color:var(--accent,#8D1D2C);color:#fff}
.vert{color:var(--green,#3f7a52)}.gris{color:var(--muted,#6e675e)}
`

function panneau({ titre = 'Nouvelle publication', etape, connu = '', fil, saisie = 'Réponds ou choisis une option' }) {
  const bloc = (m) => {
    if (m.r) return `<div class="cmp-r">${m.r}</div>`
    const ch = (m.ch || []).map((c, i) => {
      const on = Array.isArray(m.on) ? m.on.includes(i) : m.on === i
      return `<span class="cmp-b${on ? ' on' : ''}${(m.off || []).includes(i) ? ' off' : ''}">${c}</span>`
    }).join('')
    return `<div class="cmp-q">${m.q}${ch ? `<div class="cmp-ch">${ch}</div>` : ''}${m.note ? `<div class="cmp-note">${m.note}</div>` : ''}${m.go ? `<span class="cmp-go">${m.go}</span>` : ''}</div>`
  }
  return `<div class="cmp"><div class="cmp-tete"><img src="${PORTRAIT}"><div><b>${titre}</b><small>Community manager · Facebook et Instagram</small></div>
    <span class="sp"></span><span class="et">${etape}</span><span class="x">×</span></div>
    ${connu ? `<div class="cmp-connu">${connu}</div>` : ''}
    <div class="cmp-fil">${fil.map(bloc).join('')}</div>
    <div class="cmp-pied"><span class="in">${saisie}</span><span class="cmp-b">Micro</span><span class="cmp-b">Envoyer</span></div></div>`
}

async function poser(p, html, apres) {
  await p.evaluate(([css, html]) => {
    const s = document.createElement('style'); s.textContent = css; document.head.appendChild(s)
    const d = document.createElement('div'); d.innerHTML = html; document.body.appendChild(d)
    if (html.includes('class="cmp"')) document.body.classList.add('mq-avec-panneau')
  }, [CSS, html])
  if (apres) await p.evaluate(apres)
  await p.waitForTimeout(300)
}

// « Nouvelle publication » dans la barre du calendrier, à côté de « Relire ».
const boutonCalendrier = () => {
  const relire = [...document.querySelectorAll('button')].find((b) => b.textContent.includes('Relire'))
  if (!relire) return
  const n = document.createElement('button'); n.className = 'btn btn--sm mq-plus'; n.textContent = '+ Nouvelle publication'
  relire.parentNode.insertBefore(n, relire)
}

const ECRANS = {
  // ——— avant ———
  'v1-calendrier': async (b) => { const p = await page(b); await marketing(p, 'calendar'); return p },
  'v2-campagne': async (b) => { const p = await page(b); await marketing(p, 'builder'); return p },
  'v3-creer-post': async (b) => { const p = await page(b); await marketing(p, 'social-post'); return p },
  'v4-calendrier-editorial': async (b) => { const p = await page(b); await marketing(p, 'social-cal'); return p },
  'v5-regie': async (b) => { const p = await page(b); await regie(p); return p },
  'v6-editeur-film': async (b) => { const p = await page(b); await editeur(p, false); return p },

  // ——— après ———
  // 1j : depuis le calendrier (clic sur le lundi 21) : la date est connue, il commence par le type.
  'a1-questions': async (b) => {
    const p = await page(b); await marketing(p, 'calendar')
    await poser(p, panneau({
      etape: 'Étape 1 sur 3',
      connu: 'Depuis le calendrier : <b>lundi 21 décembre</b>',
      fil: [
        { q: 'On publie quoi ?', ch: ['Post photo', 'Story', 'Reel', 'Carrousel', 'Événement'], on: 1 },
        { r: 'Une story' },
        { q: 'À partir de quoi ?', ch: ['Vidéo écran magasin', 'Photo produit', 'Offre du moment', 'Je décris'], on: 0 },
        { r: 'Vidéo écran magasin' },
        { q: 'Laquelle ? Les vidéos qui passent en ce moment sur les écrans.', ch: ['Bûche praliné · Halle', 'Bûche chocolat · Halle', 'Bûche cheesecake · Halle', 'Toutes les bûches · Halle', 'Voir les 7'], on: 0 },
        { r: 'Bûche praliné · Halle' },
        { q: 'Pour quel magasin ?', ch: ['Halle', 'Plusieurs…', 'Tout le réseau'], on: 0, note: 'Seules les Pages reliées à Meta sont proposées. La vidéo est celle des écrans de Halle.' },
      ],
    }), boutonCalendrier)
    return p
  },
  // Mes animations : le community manager propose les animations faites dans l'éditeur de film, ou d'en créer une.
  'a8-mon-animation': async (b) => {
    const p = await page(b); await marketing(p, 'calendar')
    await poser(p, panneau({
      etape: 'Étape 1 sur 3',
      connu: 'Depuis le calendrier : <b>lundi 21 décembre</b>',
      fil: [
        { q: 'On publie quoi ?', ch: ['Post photo', 'Story', 'Reel', 'Carrousel', 'Événement'], on: 1 },
        { r: 'Une story' },
        { q: 'À partir de quoi ?', ch: ['Vidéo écran magasin', 'Mon animation', 'Photo produit', 'Offre du moment', 'Je décris'], on: 1 },
        { r: 'Mon animation' },
        { q: 'Laquelle ? Les animations faites dans l’éditeur de film.', ch: ['Bûche praliné · story · 7,5 s', 'Créer une animation'], on: 1,
          note: 'Créer une animation ouvre l’éditeur de film au format Story. Une fois enregistrée, on reprend ici.' },
      ],
    }), boutonCalendrier)
    return p
  },
  // L'éditeur de film au format Story : 1080 × 1920, les bandes réservées hachurées, « Publier en story ».
  'a9-editeur-story': async (b) => { const p = await page(b); await editeur(p, true); return p },
  // 1k : depuis la régie (« Publier en story ») : type, source et magasin sont connus, il commence par les réseaux.
  'a2-questions-suite': async (b) => {
    const p = await page(b); await marketing(p, 'calendar')
    await poser(p, panneau({
      etape: 'Étape 2 sur 3',
      connu: 'Depuis l’affichage dynamique : <b>story</b> · vidéo écran <b>« Bûche praliné »</b> · <b>Halle</b>',
      fil: [
        { q: 'Sur quels réseaux ?', ch: ['Facebook', 'Instagram', 'Les deux'], on: 2 },
        { r: 'Les deux' },
        { q: 'Quand ?', ch: ['Maintenant', 'Lundi 21 déc. · 11:30', 'Autre date'], on: 1, note: 'Lundi 11:30 : le meilleur créneau de la Page de Halle sur les 4 dernières semaines.' },
        { r: 'Lundi 21 déc. · 11:30' },
        { q: 'Je la booste ?', ch: ['Non', '20 €', '50 €', 'Autre montant'], on: 0, note: 'Un boost passe par la même validation que la story.' },
        { r: 'Non' },
        { q: 'J’ai tout. Je passe la vidéo en story 9:16 (textes, prix et durée repris) et je l’envoie au franchiseur pour validation.', go: 'Voir l’aperçu →' },
      ],
    }), boutonCalendrier)
    return p
  },
  // 1i : la validation du franchiseur, d'origine et finale côte à côte.
  'a3-validation': async (b) => {
    const p = await page(b); await marketing(p, 'social-cal')
    await poser(p, `<div class="val"><div class="val-c">
      <div class="val-g">
        <div class="val-t"><img src="${PORTRAIT}"><div><b>Story à valider</b><small>Préparée par le community manager · tirée de la vidéo écran « Bûche praliné », Halle</small></div></div>
        <div class="val-ap">
          <figure class="e">${media(ECRAN, 'feest-ecran-640x384.mp4')}<figcaption>Vidéo écran · 640 × 384 · 7,5 s</figcaption></figure>
          <span class="fl">→</span>
          <figure><div class="st-l"><div class="st">${media(STORY, 'feest-story-1080x1920.mp4')}<div class="z h"></div><div class="z bas"></div></div>
            <div class="st-c"><span>250 px</span><span>300 px</span></div></div><figcaption>Story · 1080 × 1920 · 7,5 s · MP4</figcaption></figure>
        </div>
        <div class="val-ok">Repris de la vidéo : textes, prix (24,90 €, prix du magasin), photo, couleurs, ordre et durée des deux scènes.
          Les bandes hachurées restent libres pour la barre du profil et le champ de réponse.</div>
      </div>
      <div class="val-d">
        <table>
          <tr><td>Où</td><td>Story Facebook + story Instagram</td></tr>
          <tr><td>Compte</td><td>L’Atelier By Halle<br><span class="gris">Page et Instagram reliés</span></td></tr>
          <tr><td>Quand</td><td>Lundi 21 déc. · 11:30</td></tr>
          <tr><td>Boost</td><td>Aucun</td></tr>
          <tr><td>Campagne</td><td>Fêtes de fin d’année 2026</td></tr>
          <tr><td>Expire</td><td class="rouge">Lundi 21 déc. · 11:30</td></tr>
        </table>
        <div class="val-btn"><span class="p">Approuver et programmer</span><div class="d"><span class="s">Corriger</span><span class="s">Refuser</span></div></div>
        <div class="val-pied">Refus ou expiration : rien n’est publié, rien n’est payé.<br>Le franchisé de Halle est prévenu ; il ne valide pas.</div>
      </div></div></div>`)
    return p
  },
  // L'assistant campagne : l'étape « Publications », le community manager appelé avec ce que la campagne sait déjà.
  'a4-campagne': async (b) => {
    const p = await page(b); await marketing(p, 'builder')
    await poser(p, panneau({
      etape: 'Étape 1 sur 3',
      connu: 'Depuis la campagne : <b>Fêtes</b> · <b>tout le réseau</b> · <b>19 déc. → 10 janv.</b>',
      fil: [
        { q: 'On publie quoi ?', ch: ['Post photo', 'Story', 'Reel', 'Carrousel', 'Événement'], on: 0 },
        { r: 'Un post photo' },
        { q: 'À partir de quoi ?', ch: ['Vidéo écran magasin', 'Photo produit', 'Offre du moment', 'Je décris'], on: 1, note: 'Produits de la campagne : les bûches de fêtes.' },
      ],
    }), () => {
      // l'étape « Publications » dans la barre des étapes, entre Contenus et Budget & validation, allumée
      const items = [...document.querySelectorAll('.hub-steps__item')]
      const contenus = items.find((it) => it.textContent.includes('Contenus'))
      if (contenus) {
        const neuf = contenus.cloneNode(true)
        const b = neuf.querySelector('button'); b.innerHTML = '<i>6</i>Publications'; b.disabled = false
        contenus.after(neuf)
        document.querySelectorAll('.hub-step').forEach((x) => x.classList.remove('is-cur'))
        b.classList.add('is-cur')
        ;[...document.querySelectorAll('.hub-steps__item')].forEach((it, k) => { const i = it.querySelector('i'); if (i) i.textContent = String(k + 1) })
        document.querySelectorAll('.hub-steps__line').forEach((l, k) => { if (k < 5) l.classList.add('is-done') })
      }
      // l'en-tête de la campagne : la période et le réseau sont connus
      const meta = document.querySelector('.hub-head__meta'); if (meta) meta.innerHTML = meta.innerHTML.replace('début à fixer → fin à fixer', '19 déc. 2026 → 10 janv. 2027').replace('Réseau · 0 boutique', 'Réseau · 4 boutiques')
      // le contenu de l'étape : les publications de la campagne
      const q = [...document.querySelectorAll('h2')].find((e) => /Quel type de campagne/i.test(e.textContent))
      const carte = q && q.parentElement
      // le résumé de droite s'efface derrière le panneau ; le bouton du bas mène à l'étape suivante
      const aside = document.querySelector('.hub-aside__kicker'); const col = aside && (aside.closest('aside') || aside.parentElement.parentElement)
      if (col) { col.style.display = 'none'; const g = col.parentElement; if (g) { g.style.gridTemplateColumns = '1fr'; g.style.display = 'grid' } }
      if (carte) { carte.style.maxWidth = 'none'; carte.style.width = '100%' }
      document.querySelectorAll('button').forEach((x) => { if (x.textContent.includes('Suivant')) x.textContent = 'Suivant : Budget & validation →' })
      if (carte) {
        carte.innerHTML = `<div class="pub" style="border:0;padding:0"><h3>Publications de la campagne<span class="sp"></span><span class="btn-mq p">+ Nouvelle publication</span></h3>
          <table><tr><th>Date</th><th>Type</th><th>Magasins</th><th>Réseaux</th><th>État</th></tr>
          <tr><td>21 déc. · 11:30</td><td>Story</td><td>Halle</td><td>Facebook, Instagram</td><td class="rouge">À valider</td></tr></table>
          <div class="vide">Le community manager prépare chaque publication ; le franchiseur la valide. Leur retour (J+1, J+7) remonte dans celui de la campagne.</div></div>`
      }
    })
    return p
  },
  // L'affichage dynamique : « Publier en story » sur la vidéo qui passe.
  'a5-regie': async (b) => {
    const p = await page(b); await regie(p)
    await poser(p, '', () => {
      const voir = [...document.querySelectorAll('a, button')].find((e) => e.textContent.trim().startsWith('Voir la diffusion'))
      if (!voir) return
      const n = voir.cloneNode(true); n.textContent = 'Publier en story'; n.classList.add('mq-plus'); n.style.marginLeft = '8px'
      n.style.background = '#8D1D2C'; n.style.color = '#fff'; n.style.borderColor = '#8D1D2C'
      voir.parentNode.insertBefore(n, voir.nextSibling)
      voir.parentNode.style.display = 'flex'; voir.parentNode.style.gap = '8px'
    })
    return p
  },
  // Après l'envoi : l'état rendu par Meta, puis les relevés J+1 et J+7.
  'a6-suivi': async (b) => {
    const p = await page(b); await marketing(p, 'social-cal')
    await poser(p, `<div class="val"><div class="val-c" style="grid-template-columns:300px 1fr">
      <div class="val-g" style="display:grid;justify-items:center;align-content:start;gap:8px">
        <div class="st">${media(STORY1, 'feest-story-1080x1920.mp4')}</div><span class="gris" style="font-size:12px">Story · Halle · lun. 21 déc. 11:30</span></div>
      <div class="val-d">
        <div class="val-t"><img src="${PORTRAIT}"><div><b>Bûche praliné · story</b><small>Fêtes de fin d’année 2026 · approuvée le 18 déc. à 16:40</small></div></div>
        <div class="pub" style="border:0;padding:0;margin-top:16px"><h3>Envoi à Meta</h3>
          <table><tr><th>Réseau</th><th>État rendu par Meta</th><th>Le</th></tr>
          <tr><td>Story Facebook</td><td class="vert">Publiée</td><td>21 déc. · 11:30</td></tr>
          <tr><td>Story Instagram</td><td class="rouge">Échec · jeton de la Page expiré</td><td>21 déc. · 11:30</td></tr></table>
          <div class="vide">Relancer renvoie seulement ce qui a échoué ; une story déjà publiée ne repart pas.</div></div>
        <div class="pub" style="border:0;padding:0;margin-top:18px"><h3>Résultats</h3>
          <table><tr><th></th><th>Portée</th><th>Interactions</th><th>Clics</th><th>Dépense</th></tr>
          <tr><td>J+1 · 22 déc.</td><td>1 240</td><td>37</td><td>12</td><td>0 €</td></tr>
          <tr><td>J+7 · 28 déc.</td><td class="gris">—</td><td class="gris">—</td><td class="gris">—</td><td class="gris">—</td></tr></table>
          <div class="vide">Les mêmes relevés comptent dans le retour de la campagne.</div></div>
      </div></div></div>`)
    return p
  },
  // Une conversation interrompue reprend à la dernière question.
  'a7-reprise': async (b) => {
    const p = await page(b); await marketing(p, 'calendar')
    await poser(p, panneau({
      titre: 'Publication en cours',
      etape: 'Étape 2 sur 3',
      connu: 'Commencée hier à 17:12 : <b>story</b> · vidéo écran <b>« Bûche praliné »</b> · <b>Halle</b> · <b>Facebook et Instagram</b>',
      fil: [
        { q: 'On reprend où on s’était arrêtés. Quand ?', ch: ['Maintenant', 'Lundi 21 déc. · 11:30', 'Autre date'], note: 'Lundi 11:30 : le meilleur créneau de la Page de Halle sur les 4 dernières semaines.' },
      ],
    }), boutonCalendrier)
    return p
  },
}

const AVANT = ['v1-calendrier', 'v2-campagne', 'v3-creer-post', 'v4-calendrier-editorial', 'v5-regie', 'v6-editeur-film']
const APRES = ['a1-questions', 'a2-questions-suite', 'a3-validation', 'a4-campagne', 'a5-regie', 'a6-suivi', 'a7-reprise', 'a8-mon-animation', 'a9-editeur-story']

// Les écrans où passent les films, filmés image par image : chaque vidéo est calée sur t, puis la page est prise.
const ANIMES = ['a3-validation', 'a6-suivi', 'a9-editeur-story']
async function filmer(b, noms) {
  const { spawn } = require('child_process')
  for (const n of noms) {
    if (SEUL && SEUL !== n) continue
    const p = await ECRANS[n](b)
    const ff = spawn('ffmpeg', ['-y', '-loglevel', 'error', '-f', 'image2pipe', '-framerate', '30', '-i', '-',
      '-vf', 'scale=1920:-2:flags=lanczos,format=yuv420p', '-c:v', 'libx264', '-preset', 'slow', '-crf', '22',
      '-movflags', '+faststart', path.join(ICI, n + '.mp4')], { stdio: ['pipe', 'inherit', 'inherit'] })
    for (let i = 0; i < 225; i++) {
      if (await p.evaluate(() => !!window.__mqSeek)) { await p.evaluate((t) => window.__mqSeek(t), i / 30); await p.waitForTimeout(60) } else
      await p.evaluate((t) => Promise.all([...document.querySelectorAll('video')].map((v) => new Promise((ok) => {
        v.pause(); v.addEventListener('seeked', () => requestAnimationFrame(() => ok()), { once: true }); v.currentTime = t
      }))), i / 30 + 0.001)
      const img = await p.screenshot({ type: 'png' })
      if (!ff.stdin.write(img)) await new Promise((r) => ff.stdin.once('drain', r))
    }
    ff.stdin.end(); await new Promise((r) => ff.on('close', r))
    await p.close()
    console.log('·', n + '.mp4')
  }
}

async function capturer(b, noms) {
  for (const n of noms) {
    if (SEUL && SEUL !== n) continue
    const p = await ECRANS[n](b)
    await p.screenshot({ path: path.join(ICI, n + '.png') })
    await p.close()
    console.log('·', n)
  }
}

// La planche : chaque avant à gauche, son après à droite.
async function planche(b) {
  const paires = [
    ['v1-calendrier', 'a1-questions', 'Calendrier marketing : « Nouvelle publication » ou clic sur un jour ouvre le community manager (écran 1j).'],
    ['v5-regie', 'a2-questions-suite', 'Affichage dynamique : « Publier en story » ; type, source et magasin sont connus, il commence par les réseaux (écran 1k).'],
    ['v4-calendrier-editorial', 'a3-validation', 'La validation du franchiseur : vidéo d’origine et story côte à côte, trois actions, expiration à l’heure prévue (écran 1i).'],
    ['v2-campagne', 'a4-campagne', 'Assistant campagne : une étape « Publications » ; type, magasins et période sont déjà connus.'],
    ['v4-calendrier-editorial', 'a6-suivi', 'Après l’envoi : l’état rendu par Meta, réseau par réseau, puis les relevés J+1 et J+7.'],
    ['v3-creer-post', 'a7-reprise', 'Une conversation interrompue reprend à la dernière question.'],
    ['v1-calendrier', 'a8-mon-animation', 'Mes animations : « Mon animation » comme source ; on en choisit une ou on en crée une.'],
    ['v6-editeur-film', 'a9-editeur-story', 'L’éditeur de film de la régie : un format Story (1080 × 1920, bandes réservées), puis « Publier en story ».'],
  ]
  const img = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f + '.png')).toString('base64')
  const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui,sans-serif;color:#1c1a17;padding:40px">
    <h1 style="margin:0 0 6px;font-size:30px">Publication Facebook et Instagram par le community manager</h1>
    <div style="color:#6e675e;margin-bottom:28px">Maquette du 18/12/2026 · à gauche l’écran d’aujourd’hui, à droite l’après · rien n’est codé</div>
    ${paires.map(([a, c, t]) => `<div style="margin-bottom:34px"><div style="font-size:17px;margin-bottom:10px">${t}</div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px"><img style="width:100%;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.12)" src="${img(a)}">
      <img style="width:100%;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.12)" src="${img(c)}"></div></div>`).join('')}
    </body></html>`
  const p = await b.newPage({ viewport: { width: 2400, height: 1000 } })
  await p.setContent(html, { waitUntil: 'load' })
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true }) // puis réduite en planche.jpg
  await p.close()
}

;(async () => {
  const b = await chromium.launch()
  if (MODE === 'avant' || MODE === 'tout') await capturer(b, AVANT)
  if (MODE === 'apres' || MODE === 'tout') await capturer(b, APRES)
  if (MODE === 'planche' || MODE === 'tout') await planche(b)
  if (MODE === 'anime') await filmer(b, ANIMES)
  await b.close()
})()
