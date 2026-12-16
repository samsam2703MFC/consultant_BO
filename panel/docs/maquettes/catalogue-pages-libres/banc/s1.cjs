module.exports=async(p)=>{
 await p.goto('http://h.test/?e=4');await p.waitForTimeout(800);
 await (await p.$('.cm-pan')).screenshot({path:require('path').join(__dirname,'..')+'/code-1-validation.png'});
 await p.click('[data-v="moins-de-pages"]');await p.waitForTimeout(1500);
 const pan=await p.$('.mep-pan');if(pan)await pan.screenshot({path:require('path').join(__dirname,'..')+'/code-2-passer-a-14.png'});else await p.screenshot({path:require('path').join(__dirname,'..')+'/code-2-passer-a-14.png',fullPage:true});
 console.log(await p.evaluate(()=>JSON.stringify({etape:__S.etape,ret:(__S.retirer||[]).map(x=>__S.pages.indexOf(x)+3),msg:__S.msg,ap:__S.apercuRet&&__S.apercuRet.etat,pc:__S.apercuRet&&__S.apercuRet.data&&__S.apercuRet.data.pageCount})));
 const t=await p.$('.mep-ret');console.log(t?await t.innerText():'pas de barre');
};
