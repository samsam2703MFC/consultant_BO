// node captures.cjs <TFB-Panel/public> <pages de generer.php> <logo> <sortie>
const {chromium}=require('playwright'),fs=require('fs');const [,,R,P,L,D]=process.argv;
const css=fs.readFileSync(__dirname+'/apres.css','utf8'),js=fs.readFileSync(__dirname+'/apres.js','utf8');
(async()=>{const b=await chromium.launch();
await Promise.all([['inventaires','/panel/stocktakings/history','material__stocktaking__history',1440],['clients','/panel/b2b/clients','b2b__clients__index',1440],['mobile','/panel/stocktakings/history','material__stocktaking__history',390]].flatMap(([n,u,f,w])=>['avant','apres'].map(async e=>{
 const p=await b.newPage({viewport:{width:w,height:w<500?844:900},deviceScaleFactor:2});
 await p.route('**/*',r=>{const x=new URL(r.request().url());if(x.host!=='x.test')return r.abort();if(x.pathname===u)return r.fulfill({contentType:'text/html',body:fs.readFileSync(`${P}/${f}.html`,'utf8').replaceAll('Dostępność w sprzedaży',e=='apres'?'Disponibilité à la vente':'Dostępność w sprzedaży').replaceAll('Okresy dostępności',e=='apres'?'Périodes de disponibilité':'Okresy dostępności')});if(x.pathname.startsWith('/partage'))return r.fulfill({path:L});const q=R+x.pathname.replace('/panel','');return fs.existsSync(q)&&fs.statSync(q).isFile()?r.fulfill({path:q}):r.fulfill({status:404,body:''})});
 p.on('dialog',d=>d.dismiss());await p.goto('http://x.test'+u);await p.waitForTimeout(300);await p.addScriptTag({path:R+'/assets/js/franchise-ui.js'});await p.waitForTimeout(100);
 if(e=='apres'){await p.addStyleTag({content:css});await p.evaluate(js)}
 if(w<500){await p.evaluate(()=>{document.getElementById('sidebar').classList.add('active');document.body.classList.add('fb-nav-open')});await p.waitForTimeout(300)}
 await p.evaluate(()=>document.fonts.ready);await p.waitForTimeout(250);await p.screenshot({path:`${D}/${n}-${e}.png`});
 console.log(n,e,await p.evaluate(()=>{const m=document.querySelector('.sidebar-menu'),w=document.querySelector('.sidebar-wrapper');return [m.scrollHeight,w.scrollHeight,document.documentElement.scrollWidth-innerWidth]}).then(String));})));await b.close()})()
