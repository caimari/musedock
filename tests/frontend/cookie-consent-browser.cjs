// Run: PLAYWRIGHT_MODULE=/path/to/playwright node tests/frontend/cookie-consent-browser.cjs
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const fs=require('fs'),path=require('path'),assert=require('assert');
const root=path.resolve(__dirname,'../..');
const js=fs.readFileSync(root+'/public/assets/themes/default/js/cookie-consent.js','utf8');
const css=fs.readFileSync(root+'/public/assets/themes/default/css/cookie-consent.css','utf8');
const fixtures=layout=>`<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style><body><div style="transform:translateZ(0);overflow:hidden"><div id="cookie-consent-popup" class="cookie-consent-popup cookie-layout-${layout}" style="display:none"><div class="cookie-popup-content"><h4>Cookies</h4><p>Optional cookies need your permission. You can reject all optional cookies or manage your preferences.</p><div class="cookie-popup-actions"><button id="cookie-manage-prefs" class="cookie-btn">Manage preferences</button><button id="cookie-reject-all" class="cookie-btn">Reject all</button><button id="cookie-accept-all" class="cookie-btn">Accept all</button></div></div></div><div id="cookie-preferences-modal" class="cookie-preferences-modal" style="display:none"><div class="modal-content"><button id="cookie-modal-close">Close</button><input type="checkbox" id="cookie-pref-analytics"><input type="checkbox" id="cookie-pref-targeting"><button id="cookie-modal-save">Save</button><button id="cookie-modal-accept-all">Accept all</button><button id="cookie-modal-reject-all">Reject all</button></div></div></div><button id="open-cookie-settings">Cookie settings</button></body>`;
(async()=>{const b=await chromium.launch({headless:true,executablePath:process.env.CHROMIUM_PATH||undefined,args:['--no-sandbox']});let passed=0;
try{
 for(const layout of ['card','bar','modal'])for(const size of [[320,568],[390,844],[667,375]])for(const blocked of [false,true]){
 const c=await b.newContext({viewport:{width:size[0],height:size[1]},isMobile:true,hasTouch:true});const p=await c.newPage();const errors=[];p.on('pageerror',e=>errors.push(e.message));await p.route('https://consent.test/**',r=>r.fulfill({contentType:'text/html',body:fixtures(layout)}));
 if(blocked)await c.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new DOMException('Blocked','SecurityError')}}));
 await p.goto('https://consent.test/'); // Script deliberately loaded after DOMContentLoaded.
 await p.addScriptTag({content:js});await p.locator('#cookie-consent-popup').waitFor({state:'visible'});
 assert(await p.locator('#cookie-consent-popup').evaluate(e=>e.parentNode===document.body));
 const rect=await p.locator('#cookie-consent-popup').boundingBox();assert(rect.x>=-1&&rect.y>=-1&&rect.x+rect.width<=size[0]+1&&rect.y+rect.height<=size[1]+1,'Popup outside viewport');
 await p.locator('#cookie-manage-prefs').click();await p.locator('#cookie-preferences-modal').waitFor({state:'visible'});await p.locator('#cookie-modal-close').click();await p.locator('#cookie-consent-popup').waitFor({state:'visible'});
 await p.locator('#cookie-reject-all').click();assert(!(await p.locator('#cookie-consent-popup').isVisible()));
 assert((await c.cookies()).some(x=>x.name==='musedock_cookie_analytics'&&x.value==='false'));
 await p.reload();await p.addScriptTag({content:js});assert(!(await p.locator('#cookie-consent-popup').isVisible()),'Rejection not remembered');
 await p.locator('#open-cookie-settings').click();await p.locator('#cookie-consent-popup').waitFor({state:'visible'});await p.locator('#cookie-accept-all').click();assert((await c.cookies()).some(x=>x.name==='musedock_cookie_analytics'&&x.value==='true'));
 assert.deepEqual(errors,[]);passed++;await c.close();
 }
 // Normal parser-time initialization, malformed preferences, analytics failures.
 const c=await b.newContext({viewport:{width:390,height:844}});const p=await c.newPage();await p.route('https://consent.test/**',r=>r.fulfill({contentType:'text/html',body:fixtures('bar')+`<script>${js}</script>`}));
 await c.addInitScript(()=>{localStorage.setItem('cookie_consent_preferences','{broken');window.MuseDockAnalytics={init(){throw new Error('Unavailable')},stop(){throw new Error('Unavailable')}}});await p.goto('https://consent.test/');await p.locator('#cookie-consent-popup').waitFor({state:'visible'});await p.locator('#cookie-accept-all').click();assert(!(await p.locator('#cookie-consent-popup').isVisible()));await c.close();passed++;
 console.log(`PASS: ${passed} browser scenarios: mobile card/bar/modal, portrait/landscape, blocked storage, delayed startup, preferences, reject/accept persistence and reopening.`);
}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1)});
