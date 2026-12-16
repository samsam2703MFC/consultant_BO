// Une paire qui ne raccourcit pas (les deux pages libres), puis une gamme vidée (Galettes + présentation : p. 12, 13).
module.exports=async(p)=>{
 await p.goto('http://h.test/?e=3');await p.waitForTimeout(500);
 await p.click('.mep-x[data-v="8"]');await p.click('.mep-x[data-v="11"]');await p.waitForTimeout(700);
 await (await p.$('.mep-ret')).screenshot({path:require('path').join(__dirname,'..')+'/code-3-retirer-quand-meme.png'});console.log(await (await p.$('.mep-ret')).innerText());
 await p.click('.mep-x[data-v="8"]');await p.click('.mep-x[data-v="11"]');
 await p.click('.mep-x[data-v="0"]');await p.click('.mep-x[data-v="10"]');await p.waitForTimeout(700);
 await (await p.$('.mep-ret')).screenshot({path:require('path').join(__dirname,'..')+'/code-4-gamme-videe.png'});console.log(await (await p.$('.mep-ret')).innerText());
 await p.click('[data-cm="mepRetOui"]');await p.waitForTimeout(800);
 console.log(await p.evaluate(()=>JSON.stringify({n:__S.nbPages,pc:__S.cat.pageCount,gs:__S.cat.gammesSansPresentation,msg:__S.msg})));
 await (await p.$('.mep-pan')).screenshot({path:require('path').join(__dirname,'..')+'/code-5-apres.png'});
};
