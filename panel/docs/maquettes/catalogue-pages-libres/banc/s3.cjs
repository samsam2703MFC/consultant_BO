// Étape 5, « Sur mon imprimante », le catalogue à 14 pages (la page 11 et la présentation d'Épiphanie retirées).
const {execFileSync}=require('child_process'),path=require('path');
module.exports=async(p)=>{
 const D=process.env.SORTIE||path.join(__dirname,'..','..','catalogue-livret-14-pages')+'/';
 await p.goto('http://h.test/?e=4');await p.waitForTimeout(500);
 const cat=await p.evaluate(()=>JSON.parse(JSON.stringify(__S.cat)));
 const pages=cat.pages.filter((x,i)=>i!==8&&i!==9);
 const c14=JSON.parse(execFileSync('php',[path.join(__dirname,'mock.php')],{input:JSON.stringify({cat,body:{pages,gammesSansPresentation:[8,9,10]}})}).toString()).data;
 await p.evaluate(c=>{const t=__t,S=__S;t.adopter(S,c);S.etape=5;S.imp.mode='livret';t.rendre(S);},c14);await p.waitForTimeout(600);
 const corps=await p.$('.cm-corps');await corps.screenshot({path:D+'code-1-etape5.png'});
 console.log(await (await p.$('.cm-livret-blanc')).innerText());
 console.log('télécharger désactivé :',await p.$eval('[data-cm="pdf"][data-v="imprimeur"]',b=>b.disabled));
 await p.click('.cm-livret-blanc [data-v="moins-de-pages"]');await p.waitForTimeout(1500);
 console.log(await p.evaluate(()=>JSON.stringify({etape:__S.etape,ret:(__S.retirer||[]).map(x=>__S.pages.indexOf(x)+3),msg:__S.msg&&__S.msg.titre})));
 const pp=await p.$('.mep-pan');if(pp)await pp.screenshot({path:D+'code-2-passer-a-12.png'});
};
