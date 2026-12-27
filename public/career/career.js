'use strict';
const $=q=>document.querySelector(q),app=$('#app'),modal=$('#dialog'),tg=window.Telegram?.WebApp;
const preview=typeof demoRequest==='function';
const paths={
 home:'M3 10 12 3 21 10V21H15V14H9V21H3Z', map:'M3 5 9 2 15 5 21 2V19L15 22 9 19 3 22ZM9 2V19M15 5V22',
 talk:'M3 4H21V18H10L5 22V18H3ZM7 9H17M7 13H14',bag:'M3 7H21V20H3ZM8 7V4H16V7M3 11Q12 16 21 11M12 12V15',
 bolt:'M14 2 4 14H11L10 22 20 9H13Z',flame:'M12 2C14 9 4 9 5 15C5 23 19 24 20 15Q21 10 17 7Q17 12 14 12Q17 6 12 2ZM12 15Q8 20 13 21Q17 20 12 15Z',
 code:'M7 6 1 12 7 18M17 6 23 12 17 18M14 3 10 21',book:'M12 6Q7 3 2 5V19Q7 17 12 20Q17 17 22 19V5Q17 3 12 6V20',
 cup:'M6 3H18V9A6 6 0 0 1 6 9ZM6 5H2Q2 12 7 11M18 5H22Q22 12 17 11M12 15V20M7 21H17',
 check:'M5 12 10 17 20 6',back:'M20 12H4M11 5 4 12 11 19',left:'M15 5 8 12 15 19',x:'M5 5 19 19M19 5 5 19',star:'M12 2 15 9 22 10 17 15 18 22 12 18 6 22 7 15 2 10 9 9Z'
};
const icon=k=>'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'+paths[k]+'"/></svg>';
const esc=s=>String(s).replace(/[&<>"']/g,c=>'&#'+c.charCodeAt(0)+';');
const num=n=>Number(n).toLocaleString('fa-IR');
const button=(act,txt,cls='primary')=>'<button class="'+esc(cls)+'" data-act="'+esc(act)+'">'+txt+'</button>';
const tile=(k,col)=>'<span class="ic" style="--accent:'+col+'">'+icon(k)+'</span>';
const meter=v=>'<div class="track"><i style="width:'+Math.min(100,Math.max(0,+v))+'%"></i></div>';
const tabs=[['home','خانه'],['map','مسیر من'],['talk','مصاحبه'],['bag','کارنامه']];
let data,page='home',busy=false,timer;
const errors={auth:'برای شروع یا تمدید نشست، از منوی ربات دوباره وارد شو.',account:'اول در گفت‌وگوی خصوصی ربات /start را بفرست و وضعیت حساب را بررسی کن.',maintenance:'آکادمی در حال به‌روزرسانی است.',limit:'کمی صبر کن و دوباره تلاش کن.',send:'ارسال به ربات انجام نشد. گفت‌وگو با ربات را بررسی کن.'};
async function request(action,extra={}){
 if(preview)return demoRequest(action,extra);
 if(!tg?.initData)throw Error(errors.auth);
 const r=await fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json'},cache:'no-store',body:JSON.stringify({action,...extra,init:tg.initData}),signal:typeof AbortSignal.timeout==='function'?AbortSignal.timeout(25000):undefined});
 const result=await r.json();
 if(!r.ok)throw Error(errors[result.error]||'دریافت اطلاعات انجام نشد. دوباره تلاش کن.');
 return result;
}
function missions(){
 return [
 ['lesson','اولین روز کاری','۳ درس را کامل کن',data.lesson,3,'book','از بخش مسیرهای ربات یک دوره انتخاب کن و سه درس را تا انتها پیش ببر. اگر قبلاً شروع کرده‌ای، از همان درس ادامه بده.'],
 ['practice','تمرین در تیم فنی','۵ تمرین متفاوت را درست حل کن',data.practice,5,'code','در بخش تمرین عملی، پنج مسئلهٔ متفاوت را حل کن. تکرار یک تمرین فقط یک بار حساب می‌شود.'],
 ['challenge','حل مسئله زیر فشار','۲ چالش متفاوت را حل کن',data.challenge,2,'cup','دو چالش از بخش منطق، الگوریتم یا اشکال‌زدایی انتخاب کن و پاسخ درست بده.'],
 ['project','تحویل به مشتری','یک پروژهٔ تأییدشده داشته باش',data.projects.length,1,'bag','یک پروژه را طبق معیارهای آن بساز و برای بازبینی بفرست. پس از تأیید مدرس به کارنامه اضافه می‌شود.'],
 ['talk','مصاحبهٔ فنی','به هر ۵ سناریو درست جواب بده',data.done.length,data.questions.length,'talk','در نقش یک توسعه‌دهنده تصمیم بگیر. بعد از هر پاسخ، بازخورد می‌گیری و می‌توانی دوباره تلاش کنی.']
 ];
}
function item(act,k,name,desc,value,ok,current){
 const marker=ok?'[OK]':current?'[>>]':'[--]';
 return button(act,'<span class="ic '+(ok?'done':'')+'" dir="ltr">'+marker+'</span><div><b>'+esc(name)+'</b><small>'+esc(desc)+'</small></div><em>'+esc(value)+'</em>'+icon('left'),'task '+(current?'current':''));

}
function roadmap(){
 const ms=missions(),n=ms.filter(m=>m[3]>=m[4]).length;
 return '<article><div class="head"><h2>نقشهٔ مسیر شغلی</h2><small>'+num(n)+' از '+num(ms.length)+' مرحله</small></div>'+meter(100*n/ms.length)+ms.map(([key,title,desc,v,max,k],i)=>item('task:'+key,k,title,desc,num(Math.min(v,max))+' از '+num(max),v>=max,i===ms.findIndex(m=>m[3]<m[4]))).join('')+'</article>';
}
function weekly(){
 const max=Math.max(1,...data.week.map(d=>d[1]));
 return '<article><div class="head"><h2>۷ روز اخیر</h2><small dir="ltr">'+num(data.week.reduce((a,b)=>a+b[1],0))+' XP</small></div><div class="bars" dir="ltr">'+data.week.map(([d,v],i)=>'<div>'+num(v)+'<i style="height:'+Math.max(2,Math.round(v/max*95))+'px;'+(!v?'background:var(--line2)':'')+'"></i>'+(i===6?'امروز':['ی','د','س','چ','پ','ج','ش'][d])+'</div>').join('')+'</div></article>';
}
function skills(){
 return '<article><h2>پیشنهاد برای مرور</h2>'+(data.skills.length?data.skills.map(s=>'<div class="skill"><div class="row"><bdi>'+esc(s.title)+'</bdi><small>'+num(s.mastery)+'٪</small></div>'+meter(s.mastery)+'</div>').join(''):'<p>فعلاً مفهومی با تسلط پایین و پاسخ اشتباه ثبت نشده.</p>')+button('open:review','مرور درس‌ها '+icon('back'),'secondary wide')+'</article>';
}
function stats(){
 return '<section class="stats">'+[['bolt','امتیاز تجربه',data.xp],['flame','روز پیاپی',data.streak],['code','تمرین حل‌شده',data.practice],['bag','پروژهٔ تأییدشده',data.projects.length]].map(([k,n,v])=>'<div class="stat"><code dir="ltr">$ cat '+({bolt:'xp',flame:'streak',code:'practice',bag:'projects'})[k]+'</code>'+tile(k,'var(--acc2)')+'<div><strong>'+esc(num(v))+'</strong><small>'+esc(n)+'</small></div></div>').join('')+'</section>';
}
function render(){
 const ms=missions(),m=ms.find(a=>a[3]<a[4]),level=1+Math.floor(Math.sqrt(data.xp/50));
 const name=Array.from(String(data.name||'دانشجو').trim().split(/\s+/)[0]||'دانشجو').slice(0,14).join('');
 $('#pwd').textContent='~/'+names[page];
 $('#session').textContent=preview?'[demo]':'[AcademyOS]';
 $('#status').textContent='~/'+names[page]+'   '+data.xp+' XP';
 $('#user').innerHTML='<b dir="ltr">[ '+esc(Number(data.xp)||0)+' XP ]</b>سطح '+esc(num(level));
 $('nav').innerHTML=tabs.map(([key,t])=>button('page:'+key,icon(key)+esc(t),key===page?'active':'')).join('');
 let html=preview?'<div class="preview">نسخهٔ نمایشی با داده‌های نمونه '+button('reset','شروع دوباره','')+'</div>':'';
 if(page==='home'){
 html+='<section class="hero"><div class="win" dir="ltr"><b>student@<span class="host">AcademyOS</span>:~$</b><span>./career --status</span><small>tty1</small></div><div class="console"><div class="copy"><div class="tag">'+'<span dir="ltr">[ ~/career ]</span> از صفر تا استخدام</div><h1>سلام '+esc(name)+'، '+(m?'آماده‌ای؟':'تبریک!')+'</h1><p>'+(m?'مأموریت بعدی تو «'+esc(m[1])+'» است. '+esc(m[2])+'.':'همهٔ مرحله‌ها را گذراندی. حالا کارنامه‌ات را ببین.')+'</p>'+button(m?'task:'+m[0]:'page:bag',(m?'ادامهٔ مأموریت':'مشاهدهٔ کارنامه')+icon('back'))+'</div>'+systemInfo(level,ms)+'</div></section>'+stats()+'<section class="grid">'+roadmap()+'<div class="stack">'+weekly()+skills()+'</div></section>';
 }else if(page==='map'){
 html+='<h1>مسیر من</h1><section class="grid">'+roadmap()+'<div class="stack">'+skills()+weekly()+'</div></section>';
 }else if(page==='talk'){
 html+='<h1>مصاحبهٔ فنی</h1><section class="grid"><article><div class="head"><h2>یک هفته در تیم توسعه</h2><small>'+num(data.done.length)+' از '+num(data.questions.length)+'</small></div>'+data.questions.map(([id,n])=>item('quiz:'+id,'talk',n,data.done.includes(id)?'مرور پاسخ':'سناریوی '+num(id),data.done.includes(id)?'کامل شد':'۱۵ XP',data.done.includes(id),!data.done.includes(id))).join('')+'</article><article><h2>روش مصاحبه</h2><p>برای هر موقعیت، بهترین تصمیم را انتخاب کن. هر پاسخ درست برای بار اول ۱۵ امتیاز دارد. اگر اشتباه کردی، توضیح را بخوان و دوباره امتحان کن.</p></article></section>';
 }else{
 html+='<h1>کارنامهٔ '+esc(data.name)+'</h1>'+stats()+'<section class="grid"><article><h2>نمونه‌کارهای تأییدشده</h2>'+(data.projects.map(n=>'<div class="note">'+esc(n)+'</div>').join('')||'<p>پس از تأیید مدرس، عنوان پروژه اینجا نمایش داده می‌شود.</p>')+button('open:project','پروژه‌ها در ربات','secondary wide')+'</article><div class="stack">'+weekly()+'<article><h2>سطح '+num(level)+'</h2><p>'+num(50*level*level-data.xp)+' امتیاز تا سطح بعدی</p>'+meter(100*(data.xp-50*(level-1)**2)/(50*(2*level-1)))+'</article></div></section>';
 }
 app.innerHTML=html;

}
function show(title,content){
 modal.innerHTML='<div class="head"><h2>'+esc(title)+'</h2><button class="close" aria-label="بستن" data-act="close">'+icon('x')+'</button></div>'+content;
 if(!modal.open)modal.showModal();
}
function quiz(id){
 const q=data.questions.find(a=>a[0]===id);
 show(q[1],'<p>'+esc(q[2])+'</p>'+q[3].map((s,i)=>button('answer:'+id+':'+i,esc(s),'choice')).join(''));
}
function toast(txt){clearTimeout(timer);$('#toast').textContent=txt;$('#toast').hidden=false;timer=setTimeout(()=>$('#toast').hidden=true,3600)}
async function load(){
 try{data=await request('load');render()}
 catch(e){app.innerHTML='<article><h2>ورود به مسیر شغلی</h2><p>'+esc(e.message===errors.auth?errors.auth:showError(e))+'</p>'+button('reload','تلاش دوباره','secondary wide')+'</article>'}
}
function showError(e){return /[آ-ی]/.test(e.message)?e.message:'اتصال برقرار نشد. دوباره تلاش کن.'}
document.addEventListener('click',async e=>{
 const el=e.target.closest('button[data-act]');if(!el||busy)return;
 const [action,key,opt]=el.dataset.act.split(':');
 busy=true;el.disabled=true;
 try{
 if(action==='theme')theme(key);
 if(action==='shell')shell();
 if(action==='cmd')runCommand(key);
 if(action==='close')modal.close();
 if(action==='reload')await load();
 if(action==='reset'&&preview){page='home';await request('reset');await load()}
 if(action==='page'){modal.close();page=key;render();scrollTo(0,0)}
 if(action==='task'){
 const m=missions().find(a=>a[0]===key);
 show(m[1],'<p>'+esc(m[6])+'</p><div class="note">'+(m[3]>=m[4]?'مرحله کامل شده':'پیشرفت فعلی · '+num(m[3])+' از '+num(m[4]))+'</div>'+button(key==='talk'?'page:talk':'open:'+key,key==='talk'?'ورود به مصاحبه':'ادامه در ربات','primary wide'));
 }
 if(action==='open'){
 if(preview){
 show('پیش‌نمایش مأموریت','<p>در نسخهٔ متصل، دکمهٔ این بخش به چت خصوصی ربات می‌آید. اینجا می‌توانی نتیجه را شبیه‌سازی کنی.</p>'+button('simulate:'+key,'شبیه‌سازی تکمیل','primary wide'));
 }else{
 await request('open',{target:key});modal.close();toast('دکمهٔ ادامه به چت ربات ارسال شد.');tg.close();
 }}
 if(action==='simulate'&&preview){data=await request('simulate',{key});modal.close();render();toast('در پیش‌نمایش ثبت شد')}
 if(action==='quiz')quiz(+key);
 if(action==='answer'){
 data=await request('answer',{id:+key,choice:+opt});render();
 const f=data.feedback,next=data.questions.find(q=>!data.done.includes(q[0]));
 show(f.correct?(f.bonus?'درست بود! ۱۵ امتیاز گرفتی':'پاسخ درست است'):'دوباره فکر کن','<p>'+esc(f.note)+'</p>'+button(!f.correct?'quiz:'+key:next?'quiz:'+next[0]:'page:bag',!f.correct?'تلاش دوباره':next?'سناریوی بعدی':'مشاهدهٔ کارنامه','primary wide'));
 }
 }catch(err){show('مشکلی پیش آمد','<p>'+esc(showError(err))+'</p>'+button('close','بستن','secondary wide'))}
 finally{busy=false;el.disabled=false}
});
const themes={green:'Matrix',amber:'Amber',cyan:'Cyan',dracula:'Dracula'};
function theme(t){
 if(!Object.hasOwn(themes,t))t='green';
 document.documentElement.dataset.theme=t;
 document.querySelectorAll('.th').forEach(el=>{
  const on=el.dataset.theme===t;
  el.classList.toggle('on',on);
  el.setAttribute('aria-pressed',String(on));
 });
 $('#themeName').textContent=themes[t];
 try{localStorage.setItem('academy_career_theme',t)}catch{}
}
function systemInfo(level,ms){
 const n=ms.filter(m=>m[3]>=m[4]).length;
 const art=[
 '╔══════════════════════╗',
 '║ ┌──────────────────┐ ║',
 '║ │                  │ ║',
 '║ │   ██             │ ║',
 '║ │     ██           │ ║',
 '║ │       ██         │ ║',
 '║ │     ██           │ ║',
 '║ │   ██    ██████   │ ║',
 '║ │                  │ ║',
 '║ └──────────────────┘ ║',
 '╚═════════╤══╤═══════●═╝',
 '       ▀▀▀▀▀▀▀▀▀▀       '
 ].join('\n');
 return '<div class="fetch" dir="ltr"><pre aria-hidden="true">'+art+'</pre><section><b>AcademyOS</b> · OS<br><span>by Trueamin</span><br><span>───────────────</span><br>Level&nbsp; <span>'+esc(level)+'</span><br>XP&nbsp;&nbsp;&nbsp;&nbsp; <span>'+esc(Number(data.xp)||0)+'</span><br>Steps&nbsp; <code>'+esc(n)+'/'+esc(ms.length)+'</code><br>Streak <span>'+esc(Number(data.streak)||0)+'d</span><div class="chips" aria-hidden="true">'+['var(--line2)','var(--err)','var(--warn)','var(--acc)','var(--acc2)','var(--txt)'].map(c=>'<i style="background:'+c+'"></i>').join('')+'</div></section></div>';
}
const routes={home:'home',map:'map',interview:'talk',report:'bag'};
const names={home:'home',map:'map',talk:'interview',bag:'report'};
function shell(){
 if(!data)return;
 const commands=[['home','خانه'],['map','مسیر'],['interview','مصاحبه'],['report','کارنامه'],['next','مرحلهٔ بعد'],['stats','آمار'],['about','دربارهٔ آکادمی']];
 show('ترمینال AcademyOS','<p>یک فرمان بنویس یا از گزینه‌ها انتخاب کن.</p><div class="helpRow">'+commands.map(([cmd,label])=>button('cmd:'+cmd,'<code>'+cmd+'</code> '+label,'secondary')).join('')+'</div><form id="terminal" dir="ltr"><label for="command">~ $</label><input id="command" autocomplete="off" spellcheck="false" autocapitalize="off" maxlength="60" placeholder="help"><button type="submit">Enter ↵</button></form><div id="result" role="status" dir="auto"></div>');
 $('#terminal').onsubmit=e=>{e.preventDefault();runCommand($('#command').value)};
 $('#command').focus();
}
function runCommand(raw){
 const cmd=raw.trim().toLowerCase().replace(/^cd +/,'').replace(/^\.\//,'');
 if(Object.hasOwn(routes,cmd)){modal.close();page=routes[cmd];render();scrollTo(0,0);return}
 if(cmd==='exit'){modal.close();return}
 if(cmd==='next'){
  const m=missions().find(a=>a[3]<a[4]);
  if(!m){runCommand('report');return}
  show(m[1],'<p>'+m[6]+'</p>'+button(m[0]==='talk'?'page:talk':'open:'+m[0],m[0]==='talk'?'ورود به مصاحبه':'ادامه در ربات','primary wide'));
  return;
 }
 let output='فرمان شناخته نشد. برای دیدن فهرست، help را وارد کن.';
 if(cmd==='help'||cmd==='ls')output='home · map · interview · report · next · stats · whoami · about · clear · exit';
 if(cmd==='stats')output='XP: '+data.xp+'\nStreak: '+data.streak+'d\nLessons: '+data.lesson+'\nPractice: '+data.practice+'\nProjects: '+data.projects.length;
 if(cmd==='whoami')output=data.name;
 if(cmd==='about')output='AcademyOS  //  by Trueamin (github.com/Trueamin)\n'+
   'مسیر یادگیری برنامه‌نویسی از تمرین تا مصاحبه\n'+
   '~/career  ·  help';
 if(cmd==='clear')output='';
 $('#result').textContent=output;
 $('#command').value='';
 $('#command').focus();
}
document.addEventListener('keydown',e=>{
 if(e.ctrlKey&&e.code==='Backquote'&&data&&!busy){
  e.preventDefault();
  if(modal.open)modal.close();else shell();
 }
});
let initial='green';
try{initial=localStorage.getItem('academy_career_theme')||initial}catch{}
theme(initial);
function tick(){$('#clock').textContent=new Date().toTimeString().slice(0,8)}
tick();setInterval(tick,1000);

tg?.ready();tg?.expand();load();
