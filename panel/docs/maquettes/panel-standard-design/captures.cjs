// node captures.cjs <TFB-Panel/public> <dossier des pages> <logo> <sortie>
const {chromium}=require('playwright'),fs=require('fs');const [,,R,P,L,D]=process.argv;
(async()=>{const b=await chromium.launch();await Promise.all(['commandes-avant','commandes-apres','rapport-avant','rapport-apres'].map(async n=>{
 const p=await b.newPage({viewport:{width:1440,height:1000},deviceScaleFactor:2,javaScriptEnabled:true});p.on('pageerror',()=>{});
 await p.route('**/*',r=>{const u=new URL(r.request().url());if(u.host!=='x.test')return r.abort();if(u.pathname==='/p')return r.fulfill({contentType:'text/html',body:fs.readFileSync(`${P}/${n}.html`)});if(u.pathname.startsWith('/partage'))return r.fulfill({path:L});if(u.pathname.includes('/ajax/'))return r.fulfill({json:{}});const x=R+u.pathname.replace('/panel','');return fs.existsSync(x)&&fs.statSync(x).isFile()?r.fulfill({path:x}):r.fulfill({status:404,body:''});});
 await p.goto('http://x.test/p');await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(400);await p.screenshot({path:`${D}/${n}.png`});}));await b.close();})();
