// Banc de « Mon catalogue » (16/12/2026) : le vrai catalogue.js, l'aperçu et l'enregistrement servis par le vrai
// CatalogueService::organise du Marketing (mock.php), rien ne part. Lancer : node run.cjs ./s1.cjs (puis ./s2.cjs) ; DSF=2.
const {chromium}=require('playwright');const {execFileSync}=require('child_process');
const path=require('path'),fs=require('fs'),os=require('os');const R=path.resolve(__dirname,'../../../../..');
const CAT=path.join(os.tmpdir(),'banc-catalogue.js');
fs.writeFileSync(CAT,fs.readFileSync(R+'/panel/public/dashboard/catalogue.js','utf8').replace(/^  window\.DbCatalogue = \{/m,'  window.__t = { etat, rendre, aRetirer, adopter, remplir, chargerVerif, mepCats };\n$&'));
const mock=(o)=>execFileSync('php',[path.join(__dirname,'mock.php')],{input:JSON.stringify(o)}).toString();
const noms={'10':'Épiphanie','8':'Noël & Nouvel An'};
(async()=>{const b=await chromium.launch();const scale=+(process.env.DSF||1);
const p=await b.newPage({viewport:{width:1280,height:1100},deviceScaleFactor:scale});
const errs=[];p.on('pageerror',e=>errs.push(e.message));const log=[];
await p.route('**/*',async r=>{const u=new URL(r.request().url()),m=r.request().method();
 if(u.pathname==='/global.css')return r.fulfill({path:R+'/shared/public/assets/ds/global.css',contentType:'text/css'});
 if(u.pathname==='/cat.css')return r.fulfill({path:R+'/panel/public/dashboard/catalogue.css',contentType:'text/css'});
 if(u.pathname==='/cat.js')return r.fulfill({path:CAT,contentType:'text/javascript'});
 if(u.pathname==='/')return r.fulfill({path:path.join(__dirname,'index.html'),contentType:'text/html'});
 const cat=await p.evaluate(()=>JSON.parse(JSON.stringify(window.__S.cat)));
 if(u.pathname.endsWith('/verifications'))return r.fulfill({contentType:'application/json',body:mock({kind:'checks',cat,noms})});
 if(u.pathname.endsWith('/document'))return; // la composition reste en attente au banc
 if(m==='POST'&&u.pathname.endsWith('/apercu')){const body=JSON.parse(r.request().postData());log.push('APERCU '+JSON.stringify({gs:body.gammesSansPresentation,n:(body.pages||[]).length}));
   await new Promise(z=>setTimeout(z,150));return r.fulfill({contentType:'application/json',body:mock({cat,body})});}
 if(m==='PUT'){const body=JSON.parse(r.request().postData());log.push('PUT '+JSON.stringify({gs:body.gammesSansPresentation,n:(body.pages||[]).length,pc:body.pageCount}));
   return r.fulfill({contentType:'application/json',body:mock({cat,body})});}
 return r.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:null})});});
module.exports={p,b,errs,log};
const scen=require(path.resolve(process.argv[2]));await scen(p,{errs,log});
console.log(log.join('\n'));console.log(errs.join('\n')||'pas d’erreur JS');await b.close();})();
