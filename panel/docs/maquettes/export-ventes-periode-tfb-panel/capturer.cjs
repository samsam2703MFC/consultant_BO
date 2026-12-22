// node capturer.cjs <page rendue en français par le gabarit de TFB-Panel> <public de TFB-Panel>
const {chromium}=require('playwright'),fs=require('fs');const [,,H,R]=process.argv;
const champ=(id,l,v)=>`<div class="col-12 col-md-6"><label class="form-label" for="${id}">${l}</label><input type="date" class="form-control" id="${id}" value="${v}" min="2025-11-17" max="2026-12-21"></div>`;
const maquette=(occupe)=>{const b=document.querySelector('#export_date').closest('.card-body');b.closest('.card').querySelector('.card-title').textContent='Export des ventes';
 b.querySelector('label').remove();const i=b.querySelector('#export_date');const r=document.createElement('div');r.className='row g-3';r.style.maxWidth='760px';r.innerHTML=window.CH;i.replaceWith(r);
 if(occupe){const x=b.querySelector('[data-sales-export=xlsx]');b.querySelectorAll('button').forEach(e=>e.disabled=true);x.querySelector('.spinner-border').classList.remove('d-none');
  const p=document.createElement('p');p.className='mt-3 mb-0';p.setAttribute('role','status');p.textContent='Jour 6 sur 14';b.querySelector('.report-actions').after(p);}};
(async()=>{const b=await chromium.launch();for(const [n,w,h,e] of [['avant-1920',1920,620,0],['apres-1920',1920,620,1],['apres-en-cours-1920',1920,660,2],['apres-390',390,1000,1]]){
 const p=await b.newPage({viewport:{width:w,height:h},deviceScaleFactor:2,locale:'fr-BE'});
 await p.route('**/*',r=>{const u=new URL(r.request().url());if(u.pathname==='/p')return r.fulfill({contentType:'text/html',body:fs.readFileSync(H)});if(u.pathname.includes('/ajax/'))return r.fulfill({json:{}});const f=R+u.pathname.replace('/panel','');return fs.existsSync(f)?r.fulfill({path:f}):r.fulfill({status:404,body:''});});
 await p.goto('http://x.test/p');await p.waitForTimeout(300);
 if(e){await p.evaluate(c=>{window.CH=c},champ('export_from','Du','2026-12-08')+champ('export_to','Au','2026-12-21'));await p.evaluate(maquette,e===2);}
 if(w<500)await p.locator('.card').nth(1).scrollIntoViewIfNeeded(),await p.evaluate(()=>document.querySelectorAll('.card')[1].scrollIntoView());
 await p.screenshot({path:`${__dirname}/${n}.png`});}await b.close();})();
