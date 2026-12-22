/* Captures avant / après et prototype cliquable des candidatures. Depuis la racine du dépôt, landing cloné à côté :
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8771 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   (cd .. && php -S 127.0.0.1:8773) &        # sert /landing/ et /consultant_BO/
 *   node panel/docs/maquettes/candidatures-emploi/construire.cjs
 * Personnes, téléphones et adresses FICTIFS ; les photos des boutiques sont remplacées par des photos de produits. */
let pw;try{pw=require('playwright')}catch(e){pw=require('/opt/node22/lib/node_modules/playwright')}
const fs=require('fs'),path=require('path'),O=__dirname,A='http://127.0.0.1:8771',Z='http://127.0.0.1:8773',MOI=Z+'/consultant_BO/panel/docs/maquettes/candidatures-emploi/';
require('./mails.js');
const D={b:'Gosselies',c:'Flexi-job',fx:'oui',hr:'',p:'Vente',disp:['0-5','0-6','1-5','1-4'],des:'2027-01-09',pr:'Sarah',no:'Exemple',te:'+32 470 00 00 00',ma:'sarah@exemple.be',me:'J’ai travaillé deux ans dans une boulangerie. Je suis libre le week-end toute l’année.',cv:'CV-Sarah-Exemple.pdf'};
const b64=o=>Buffer.from(JSON.stringify(o)).toString('base64url'),T=Math.floor(Date.now()/1000),JET='eyJhbGciOiJub25lIn0.'+b64({exp:T+3600,sub:57,id_shop:3,shop:3})+'.banc-magasin';
const shops=[['Gosselies','6041','pains-boules'],['Halle','1500','tartes-riz'],['Sombreffe','5140','sandwiches-mozza'],['Wavre','1300','pains-baguettes']].map((x,i)=>({id:i+1,name:'L’Atelier By '+x[0],city:x[0],cp:x[1],addr:'Rue Exemple 1',tel:'',illus:'img/highlights/'+x[2]+'.webp',webshop_url:'#',hours:{},svc:[]}));
const local=c=>c.route('**/*',r=>/^(https?:\/\/127\.0\.0\.1:|data:|blob:|file:)/.test(r.request().url())?r.continue():r.abort());
const mime={woff2:'font/woff2',woff:'font/woff',otf:'font/otf',ttf:'font/ttf',png:'image/png',webp:'image/webp',jpg:'image/jpeg',svg:'image/svg+xml'};
/** La page telle qu'à l'écran, sans script, styles et images dans le fichier (seules les polices chargées sont gardées). */
async function figer(p,extra=''){
  let h=await p.evaluate(()=>{const a=(t,b)=>t.replace(/url\((['"]?)(?!data:|#)([^'")]+)\1\)/g,(m,q,u)=>`url("${new URL(u,b).href}")`);
    const css=[...document.styleSheets].map(s=>{try{return a([...s.cssRules].map(r=>r.cssText).join('\n'),s.href||location.href)}catch(e){return ''}}).join('\n');
    document.querySelectorAll('img').forEach(i=>{const u=i.currentSrc||i.src;i.removeAttribute('srcset');if(u)i.setAttribute('src',u)});
    const d=document.documentElement.cloneNode(true);d.querySelectorAll('script,link,style,noscript,iframe,video').forEach(x=>x.remove());const s=document.createElement('style');s.textContent=css;d.querySelector('head').appendChild(s);return '<!doctype html>'+d.outerHTML});
  const vus=new Set(await p.evaluate(()=>performance.getEntriesByType('resource').map(r=>r.name.split('?')[0])));
  const us=[...new Set([...h.matchAll(/http:\/\/127\.0\.0\.1:\d+\/[^\s"'<>()&]+/g)].map(m=>m[0]))].filter(u=>mime[u.split('?')[0].split('.').pop()]).sort((x,y)=>y.length-x.length);
  for(const u of us){const n=u.split('?')[0],e=n.split('.').pop();let v='data:,';if(vus.has(n)){const r=await p.request.get(u);if(r.ok())v=`data:${mime[e]};base64,`+(await r.body()).toString('base64')}h=h.split(u).join(v)}
  return h.replace('</body>',()=>extra+'</body>')}
(async()=>{const b=await pw.chromium.launch({args:["--lang=fr-BE"],env:{...process.env,LANG:"fr_BE.UTF-8",LANGUAGE:"fr"}}),shot=(p,f,o={})=>p.screenshot({path:path.join(O,f),...o});const js=f=>fs.readFileSync(path.join(O,f),'utf8');
const nc=async o=>{const c=await b.newContext({deviceScaleFactor:2,locale:'fr-BE',timezoneId:'Europe/Brussels',...o});await local(c);return c};
async function site(){const c=await nc({viewport:{width:1440,height:900}});await c.route('**/lp_api.php*',r=>r.fulfill({json:/r=od/.test(r.request().url())?{}:{shops,shop_photos:{},shop_info:{},i18n:{}}}));const p=await c.newPage();p.on('pageerror',e=>console.log('site:',e.message));
  await p.goto(Z+'/landing/index.html',{waitUntil:'load'});await p.waitForSelector('.shop');await p.waitForTimeout(1200);
  await p.addStyleTag({content:'main>:not(#boutiques),#hero,#lpc,.lpc,[class*=consent],[id*=consent]{display:none!important}#boutiques{margin-top:0!important;padding-top:48px!important}'});
  await p.evaluate(()=>{document.querySelectorAll('.shop img').forEach(i=>i.loading='eager');scrollTo(0,0)});await p.waitForTimeout(800);await shot(p,'1-site-avant.png');
  await p.evaluate(()=>{const n=document.querySelector('#navLinks a[href*="livraison-bureau"]'),e=n.cloneNode();e.textContent='Emploi';e.removeAttribute('data-i18n');e.href='#emploi';e.dataset.emploi='';n.after(e);document.querySelectorAll('.shop').forEach(s=>{const a=document.createElement('a');a.href='#emploi';a.textContent='Travailler ici';a.dataset.emploi=['Gosselies','Halle','Sombreffe','Wavre'].find(v=>s.textContent.includes(v));s.querySelector('.shop__acts').appendChild(a)})});
  await shot(p,'1-site-apres.png');const h=await figer(p,`<script>document.addEventListener('click',e=>{const a=e.target.closest('a,button');if(a){e.preventDefault();if('emploi' in a.dataset)parent.postMessage({quoi:'emploi',b:a.dataset.emploi},'*')}})<\/script>`);await c.close();return h}
async function form(){const c=await nc({viewport:{width:1440,height:900}}),p=await c.newPage();p.on('pageerror',e=>console.log('form:',e.message));await p.goto(MOI+'emploi.html?boutique=Gosselies',{waitUntil:'networkidle'});const v=await figer(p);
  await p.evaluate(()=>remplir());await shot(p,'2-formulaire.png',{fullPage:true});await p.click('#go');await p.waitForTimeout(300);await shot(p,'3-envoye.png');
  await c.close();const m=await nc({viewport:{width:390,height:844},isMobile:true,hasTouch:true}),q=await m.newPage();await q.goto(MOI+'emploi.html?boutique=Gosselies',{waitUntil:'networkidle'});await q.evaluate(()=>remplir());await shot(q,'2-formulaire-telephone.png',{fullPage:true});
  console.log('téléphone, débordement :',await q.evaluate(()=>document.documentElement.scrollWidth-innerWidth));
  // manques signalés
  await q.reload();await q.click('#go');console.log('vide :',await q.textContent('#er'));await m.close();
  // le figé est pris avant le script : on repart d'une page neuve sans choix, en remettant le script d'origine
  const src=js('emploi.html'),sc=src.match(/<script>([\s\S]*?)<\/script>/)[1],corps=src.match(/<body>([\s\S]*?)<script>/)[1],lg=v.match(/<img[^>]*alt="L'Atelier By[^>]*src="(data[^"]+)"|<img[^>]*src="(data[^"]+)"[^>]*alt="L'Atelier By/),im=v.match(/src="(data:image\/webp[^"]+)"/);
  return v.replace(/<body>[\s\S]*<\/body>/,()=>'<body>'+corps.replace('/landing/img/brand/logo.png',()=>lg[1]||lg[2]).replace('/landing/img/highlights/pains-boules.webp',()=>im[1])+'<script>'+sc+'<\/script></body>')}
async function mails(){const c=await nc({viewport:{width:760,height:860}}),p=await c.newPage();await c.route('**/__m',r=>r.fulfill({contentType:'text/html',body:''}));await p.goto(Z+'/__m');const f=`<style>@font-face{font-family:Gotham;src:url(/landing/fonts/Gotham_Book.woff2)}@font-face{font-family:Gotham;font-weight:500;src:url(/landing/fonts/Gotham_Medium.woff2)}@font-face{font-family:Vank;src:url(/landing/fonts/GC_Vank.woff2)}</style>`;
  await p.setContent(mailMagasin(D)+f,{waitUntil:'networkidle'});await shot(p,'4-mail-magasin.png',{fullPage:true});await p.setContent(mailCandidat(D)+f,{waitUntil:'networkidle'});await shot(p,'4-mail-candidat.png');await c.close()}
async function dash(){const c=await nc({viewport:{width:1440,height:940}});await c.addInitScript(([j,t])=>localStorage.setItem('tfb-magasin:3',JSON.stringify({acces:j,renouvellement:null,expireAcces:t+3600,expireSession:t+43200})),[JET,T]);
  await c.route('**/api/cockpit/acces/moi',r=>r.fulfill({json:{connecte:true,role:'franchise',nom:'Banc',shops:['3']}}));await c.route('**/dashboard/barre/alertes*',async r=>{const x=await r.fetch(),d=await x.json().catch(()=>({}));d.alertes=[];return r.fulfill({json:d})});
  await c.route('**/dashboard/barre/notifications?*',async r=>{const x=await r.fetch(),d=await x.json().catch(()=>null);if(d&&d.notifications)d.notifications.forEach(n=>{if(n.priorite==='urgent')n.priorite='warning'});return r.fulfill({json:d})});
  const p=await c.newPage();p.on('pageerror',e=>console.log('dash:',e.message));await p.goto(A+'/dashboard/index.html?shop=3&vue=equipe',{waitUntil:'domcontentloaded'});await p.waitForSelector('.eqp-fiche');await p.waitForSelector('.bar .bar-n');await p.waitForTimeout(3500);await p.addStyleTag({content:'.tu-annonce{display:none!important}'});await shot(p,'5-dashboard-avant.png');
  await p.addScriptTag({path:path.join(O,'mails.js')});const fig=await figer(p,'<script>'+js('mails.js')+'\n'+js('dashboard-apres.js')+'\ncandidatures.poser();<\/script>');
  // le vrai dashboard redessine sa page : les captures « après » se font sur la page figée
  await c.close();const c2=await nc({viewport:{width:1440,height:940}}),q=await c2.newPage();q.on('pageerror',e=>console.log('après:',e.message));await q.setContent(fig,{waitUntil:'load'});await q.waitForTimeout(500);
  await q.click('.bar [data-bar="n"]');await shot(q,'5-dashboard-notification.png');await q.click('[data-cd-voir]');await shot(q,'6-dashboard-candidatures.png');
  await q.click('[data-cd="recherche"]');await shot(q,'7-dashboard-recherche.png');await q.click('[data-cd="fermer"]');
  await q.selectOption('[data-cd-s]','vue');console.log('après suivi, rail :',await q.textContent('.cd-n'),'· cloche :',await q.textContent('.bar-n'));await c2.close();return fig}
const [hs,hf,,hd]=await Promise.all([site(),form(),mails(),dash()]);
const lire=f=>fs.readFileSync(path.join(O,'../../../../../landing',f)).toString('base64'),logo='data:image/png;base64,'+lire('img/brand/logo.png'),ff=`<style>@font-face{font-family:Gotham;src:url(data:font/woff2;base64,${lire('fonts/Gotham_Book.woff2')})}@font-face{font-family:Gotham;font-weight:500;src:url(data:font/woff2;base64,${lire('fonts/Gotham_Medium.woff2')})}@font-face{font-family:Vank;src:url(data:font/woff2;base64,${lire('fonts/GC_Vank.woff2')})}</style>`;
const S=x=>JSON.stringify(x).replace(/</g,'\\u003c');
fs.writeFileSync(path.join(O,'prototype.html'),`<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Candidatures par magasin : maquette cliquable</title>${ff}<style>
*{box-sizing:border-box}html,body{height:100%;margin:0}body{display:flex;flex-direction:column;font:400 14px/1.4 Gotham,system-ui,sans-serif;background:#222;color:#fff}
nav{display:flex;align-items:center;gap:6px;padding:9px 14px;overflow-x:auto;flex:none}nav button{flex:none;border:0;border-radius:8px;background:transparent;color:#d8d2ca;font:inherit;padding:9px 13px;cursor:pointer}nav button:hover{color:#fff}nav button.on{background:#fff;color:#222}nav button:focus-visible{outline:2px solid #F2C9A0}nav i{flex:1}nav .x{color:#F2C9A0}
main{flex:1;min-height:0;display:flex;justify-content:center;background:#cfc8bf}iframe{border:0;width:100%;height:100%;background:#fff;display:none}iframe.on{display:block}iframe.tel{max-width:390px}</style>
<nav aria-label="Étapes"><button data-v="site">1. Site</button><button data-v="form">2. Formulaire</button><button data-v="mag">3. E-mail au magasin</button><button data-v="can">E-mail au candidat</button><button data-v="dash">4. Dashboard</button><i></i><button class="x" id="r">Remplir l’exemple</button><button class="x" id="t">Vue téléphone</button></nav><main>${['site','form','mag','can','dash'].map(k=>`<iframe id="${k}" title="${k}"></iframe>`).join('')}</main>
<script>${js('mails.js')}
const P={site:${S(hs)},form:${S(hf)},dash:${S(hd)}},LOGO=${S(logo)},FF=${S(ff)};let D=${S(D)},V='site';const $=i=>document.getElementById(i);
function mails(){$('mag').srcdoc=(mailMagasin(D)+FF+'<script>document.addEventListener("click",e=>{const a=e.target.closest("a");if(a){e.preventDefault();if("dash" in a.dataset)parent.postMessage({quoi:"dash"},"*")}})<\\/script>').replace('/landing/img/brand/logo.png',LOGO);$('can').srcdoc=(mailCandidat(D)+FF).replace('/landing/img/brand/logo.png',LOGO)}
function aller(v){V=v;document.querySelectorAll('iframe').forEach(f=>f.classList.toggle('on',f.id===v));document.querySelectorAll('[data-v]').forEach(b=>b.classList.toggle('on',b.dataset.v===v));$('r').style.visibility=v==='form'?'':'hidden';$('t').style.visibility=v==='dash'?'hidden':''}
Object.keys(P).forEach(k=>$(k).srcdoc=P[k]);mails();aller('site');
document.querySelector('nav').addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;if(b.dataset.v)aller(b.dataset.v);if(b.id==='r')$('form').contentWindow.postMessage({quoi:'remplir'},'*');if(b.id==='t'){const on=$('form').classList.contains('tel');['site','form','mag','can'].forEach(k=>$(k).classList.toggle('tel',!on));b.textContent=on?'Vue téléphone':'Vue ordinateur'}});
addEventListener('message',e=>{const m=e.data||{};if(m.quoi==='emploi'){if(m.b)$('form').contentWindow.postMessage({quoi:'boutique',b:m.b},'*');aller('form')}if(m.quoi==='candidature'){D=m.d;mails();if(D.b==='Gosselies')$('dash').contentWindow.postMessage({quoi:'ajouter',d:D},'*')}if(m.quoi==='dash'){aller('dash');if(D.b==='Gosselies')$('dash').contentWindow.postMessage({quoi:'voir'},'*')}if(m.quoi==='contrats')$('form').contentWindow.postMessage(m,'*')});
<\/script></html>`);
// le prototype, de bout en bout
const c=await nc({viewport:{width:1440,height:900}}),p=await c.newPage();p.on('pageerror',e=>console.log('proto:',e.message));await p.goto('file://'+path.join(O,'prototype.html'));await p.waitForTimeout(1500);
await p.frameLocator('#site').locator('.shop a[data-emploi="Gosselies"]').click();await p.waitForTimeout(300);const f=p.frameLocator('#form');console.log('titre :',await f.locator('h1').textContent());await p.click('#r');await f.locator('#pr').fill('Nora');await f.locator('#go').click();await p.waitForTimeout(400);
await p.click('[data-v="mag"]');console.log('mail :',await p.frameLocator('#mag').locator('h1').textContent());await p.frameLocator('#mag').locator('[data-dash]').click();await p.waitForTimeout(400);console.log('fiche :',await p.frameLocator('#dash').locator('.nm').textContent());
await p.screenshot({path:process.env.S?process.env.S+'/proto.png':path.join(O,'proto.png')});await b.close();console.log('prototype :',(fs.statSync(path.join(O,'prototype.html')).size/1e6).toFixed(1),'Mo')})().catch(e=>{console.error(e);process.exit(1)});
