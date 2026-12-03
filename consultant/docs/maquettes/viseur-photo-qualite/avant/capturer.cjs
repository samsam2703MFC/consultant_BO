const {chromium}=require('playwright'),fs=require('fs'),path=require('path');
// La capture « avant » : la vraie vue checklist de l'app Cuisine, caméra simulée par une vraie photo de comptoir.
// 1. KITCHEN=… php avant/rendre_checklist.php > /tmp/avant/avant.html
// 2. ffmpeg -loop 1 -i ../controles-qualite/photos/1207.jpg -t 1 -r 10 -vf "scale=720:960,format=yuv420p" /tmp/avant/cam_1207.y4m
// 3. node avant/capturer.cjs /tmp/avant   (écrit avant-2-camera.png dans ce dossier)
const S=process.argv[2],root=process.env.KITCHEN||'/home/user/TFB-Kitchen';
(async()=>{
 const browser=await chromium.launch({args:['--use-fake-ui-for-media-stream','--use-fake-device-for-media-stream','--use-file-for-fake-video-capture='+path.join(S,'cam_1207.y4m')]});
 const ctx=await browser.newContext({viewport:{width:768,height:1024},deviceScaleFactor:2,ignoreHTTPSErrors:true,permissions:['camera']});
 const page=await ctx.newPage();const errs=[];page.on('pageerror',e=>errs.push(e.message));
 await page.route('**/*',async route=>{const url=new URL(route.request().url()),p=url.pathname;
  if(p.includes('/assets/')){const f=path.join(root,'public',p.slice(p.indexOf('/assets/')+1));return route.fulfill({contentType:f.endsWith('.js')?'application/javascript':f.endsWith('.css')?'text/css':f.endsWith('.woff2')?'font/woff2':'application/octet-stream',body:fs.existsSync(f)?fs.readFileSync(f):''});}
  if(p.includes('/ajax/'))return route.fulfill({json:{success:true,total:0,count:0}});
  if(p.endsWith('/checklists'))return route.fulfill({contentType:'text/html',body:fs.readFileSync(path.join(S,'avant.html'))});
  return route.fulfill({contentType:'text/plain',body:''});});
 await page.goto('https://kitchen.test/kitchen/checklists?date=2026-12-03&checklist_id=43&wizard=1');
 await page.waitForSelector('[data-cw-task-id]:visible');
 console.log('visible task', await page.locator('[data-cw-task-id]:visible').getAttribute('data-cw-task-id'));
 await page.screenshot({path:path.join(S,'avant-1-tache.png')});
 await page.locator('#modalOpenCameraBtn').click();
 await page.waitForFunction(()=>{const v=document.getElementById('modalCameraVideo');return v&&v.videoWidth>0;},null,{timeout:8000});
 await page.waitForTimeout(600);
 const box=await page.locator('#modalCameraWrap').boundingBox();console.log('camwrap',JSON.stringify(box));
 await page.locator('#modalCameraWrap').scrollIntoViewIfNeeded();
 await page.screenshot({path:path.join(S,'avant-2-camera.png')});
 await page.screenshot({path:path.join(S,'avant-2-camera-full.png'),fullPage:true});
 console.log('errors',errs);
 await browser.close();})().catch(e=>{console.error(e);process.exit(1)});
