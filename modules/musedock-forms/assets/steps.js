/* Un formulario, varias pantallas. Sin JavaScript se ven todas seguidas y funciona igual. */
document.querySelectorAll('.md-steps').forEach((box)=>{
 const steps=[...box.querySelectorAll(':scope > .md-step')];if(steps.length<2)return;
 const form=box.closest('form');let at=Math.min(steps.length-1,Math.max(0,Number(box.dataset.start)||0));
 const progress=document.createElement('div');progress.className='md-progress';progress.setAttribute('aria-live','polite');
 const text=document.createElement('span');const bar=document.createElement('span');bar.className='md-bar';const fill=document.createElement('i');bar.append(fill);progress.append(text,bar);box.prepend(progress);
 const valid=(step)=>[...step.querySelectorAll('input,select,textarea')].every((c)=>c.reportValidity());
 const show=(n,focus)=>{at=n;steps.forEach((s,i)=>{s.hidden=i!==n;});text.textContent=box.dataset.count.replace('{n}',n+1).replace('{t}',steps.length);fill.style.width=((n+1)/steps.length*100)+'%';
  if(focus){const first=steps[n].querySelector('input:not([type=hidden]),select:not([hidden]),textarea');if(first)first.focus({preventScroll:true});(window.parent===window?form:document.body).scrollIntoView({block:'start',behavior:'smooth'});}};
 steps.forEach((step,i)=>{
  const row=document.createElement('div');row.className='md-step-nav';
  if(i>0){const back=document.createElement('button');back.type='button';back.className='md-back';back.textContent=box.dataset.back;back.addEventListener('click',()=>show(i-1,true));row.append(back);}
  if(i<steps.length-1){const next=document.createElement('button');next.type='button';next.textContent=box.dataset.next;next.addEventListener('click',()=>{if(valid(step))show(i+1,true);});row.append(next);}
  else{const submit=step.querySelector('button:not([type=button])');if(submit)row.append(submit);}
  step.append(row);
 });
 // Intro pasa a la pantalla siguiente en vez de enviar a medias.
 form.addEventListener('keydown',(e)=>{if(e.key==='Enter'&&e.target.matches('input')&&at<steps.length-1){e.preventDefault();if(valid(steps[at]))show(at+1,true);}});
 const pass=form.querySelector('[name=password]'),again=form.querySelector('[name=password_confirmation]');
 if(pass&&again&&box.dataset.mismatch){const check=()=>again.setCustomValidity(again.value&&again.value!==pass.value?box.dataset.mismatch:'');pass.addEventListener('input',check);again.addEventListener('input',check);}
 // Un grupo de casillas obligatorio necesita al menos una marcada.
 form.querySelectorAll('fieldset[data-required]').forEach((group)=>{const all=[...group.querySelectorAll('input[type=checkbox]')];if(!all.length)return;const check=()=>all[0].setCustomValidity(all.some((c)=>c.checked)?'':box.dataset.choose);group.addEventListener('change',check);check();});
 show(at,false);
});
