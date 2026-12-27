/* Editor visual de formularios. El JSON (en «Opciones avanzadas») sigue siendo la única definición guardada. */
document.querySelectorAll('form.md-builder').forEach((form)=>{
 const area=form.querySelector('textarea[name=fields]'),ui=form.querySelector('.md-builder-ui'),T=JSON.parse(form.dataset.texts),locked=JSON.parse(form.dataset.locked),later=form.dataset.deferred==='1',extras=JSON.parse(form.dataset.extras||'{}'),flags=extras.flags||[],packs=extras.packs||[],flagInput=form.querySelector('[name=flags]');
 const marked={};flags.forEach((f)=>{marked[f.id]=new Set(f.keys);});
 const allowed=(flag,field)=>!locked.includes(field.key)&&!(flag.not||[]).includes(field.type)&&(!flag.needs||marked[flag.needs].has(field.key));
 const el=(tag,props={},...kids)=>{const n=document.createElement(tag);Object.assign(n,props);n.append(...kids);return n;};
 let steps=[],open=null;
 const read=()=>{const list=JSON.parse(area.value);if(!Array.isArray(list))throw new Error('json');steps=[];let cur={label:'',deferred:false,fields:[]};
  list.forEach((f)=>{if(f.type==='step'){if(cur.fields.length)steps.push(cur);cur={label:f.label||'',deferred:!!f.deferred,fields:[]};}else cur.fields.push(f);});steps.push(cur);
  if(!steps.some((s)=>!s.deferred))steps.unshift({label:'',deferred:false,fields:[]});
  // Lo que crea la cuenta siempre está en la primera pantalla.
  const first=steps.find((s)=>!s.deferred);steps.filter((s)=>s.deferred).forEach((s)=>{s.fields.filter((f)=>locked.includes(f.key)).forEach((f)=>first.fields.push(f));s.fields=s.fields.filter((f)=>!locked.includes(f.key));});
  if(later&&!steps.some((s)=>s.deferred))steps.push({label:'',deferred:true,fields:[]});};
 const ordered=()=>[...steps.filter((s)=>!s.deferred),...steps.filter((s)=>s.deferred)];
 const save=()=>{const out=[];ordered().filter((s)=>s.fields.length).forEach((s,i)=>{if(i>0||s.label||s.deferred)out.push({key:'step_'+(i+1),type:'step',label:s.label,...(s.deferred?{deferred:true}:{})});out.push(...s.fields);});area.value=JSON.stringify(out,null,2);
  if(flags.length&&flagInput){const all=steps.flatMap((s)=>s.fields),data={};flags.forEach((f)=>{data[f.id]=all.filter((q)=>marked[f.id].has(q.key)&&allowed(f,q)).map((q)=>q.key);});flagInput.value=JSON.stringify(data);}};
 const summary=(field)=>(T.types[field.type]||field.type)+(field.required?' · '+T.required:'')+flags.filter((f)=>marked[f.id].has(field.key)&&allowed(f,field)).map((f)=>' · '+(f.short||f.label)).join('');
 const name=(s)=>{const group=steps.filter((x)=>x.deferred===s.deferred);return (s.deferred?T.later+' · '+T.section:T.screen)+' '+(group.indexOf(s)+1)+(s.label?': '+s.label:'');};
 const changed=()=>{save();draw();};
 const button=(text,title,fn,cls)=>{const b=el('button',{type:'button',textContent:text,title,className:cls||'md-mini'});b.setAttribute('aria-label',title);b.addEventListener('click',fn);return b;};
 const row=(field,step)=>{
  const i=step.fields.indexOf(field),fixed=locked.includes(field.key),box=el('div',{className:'md-q'+(open===field?' open':'')});
  const title=el('button',{type:'button',className:'md-q-title'},el('strong',{textContent:field.label||T.newField}),el('small',{textContent:summary(field)}));
  title.setAttribute('aria-expanded',String(open===field));title.addEventListener('click',()=>{open=open===field?null:field;draw();});
  const where=el('select',{title:T.moveTo});where.setAttribute('aria-label',T.moveTo);
  ordered().forEach((s)=>{if(s.deferred&&fixed)return;where.append(el('option',{textContent:name(s),value:String(steps.indexOf(s)),selected:s===step}));});
  where.addEventListener('change',()=>{step.fields.splice(i,1);steps[Number(where.value)].fields.push(field);changed();});
  const swap=(d)=>()=>{const j=i+d;if(j<0||j>=step.fields.length)return;[step.fields[i],step.fields[j]]=[step.fields[j],step.fields[i]];changed();};
  const head=el('div',{className:'md-q-head'},title,where,button('↑',T.up,swap(-1)),button('↓',T.down,swap(1)));
  if(!fixed)head.append(button('×',T.remove,()=>{if(confirm(T.confirm)){step.fields.splice(i,1);changed();}}));
  box.append(head);
  if(open===field){
   const body=el('div',{className:'md-q-body'}),strong=title.querySelector('strong'),small=title.querySelector('small');
   const label=el('input',{value:field.label||''});label.addEventListener('input',()=>{field.label=label.value;strong.textContent=label.value||T.newField;save();});body.append(el('label',{textContent:T.label}),label);
   if(fixed)body.append(el('p',{className:'text-muted',textContent:T.locked}));
   else{
    const type=el('select');Object.entries(T.types).forEach(([k,v])=>type.append(el('option',{value:k,textContent:v,selected:k===field.type})));type.addEventListener('change',()=>{field.type=type.value;if(['select','checkboxes'].includes(field.type)&&!field.options)field.options=[];changed();});body.append(el('label',{textContent:T.type}),type);
    if(['select','checkboxes'].includes(field.type)){const o=el('textarea',{value:(field.options||[]).join('\n'),rows:6});o.addEventListener('input',()=>{field.options=o.value.split('\n').map((v)=>v.trim()).filter(Boolean);save();});body.append(el('label',{textContent:T.options}),o);}
    const req=el('input',{type:'checkbox',checked:!!field.required});req.addEventListener('change',()=>{field.required=req.checked;small.textContent=summary(field);save();});body.append(el('label',{},req,' '+T.required));
    flags.forEach((f)=>{if((f.not||[]).includes(field.type))return;const c=el('input',{type:'checkbox',checked:marked[f.id].has(field.key)&&allowed(f,field),disabled:!!f.needs&&!marked[f.needs].has(field.key)});c.addEventListener('change',()=>{marked[f.id][c.checked?'add':'delete'](field.key);changed();});body.append(el('label',{},c,' '+f.label));});
   }
   body.append(el('p',{className:'text-muted',textContent:T.key+': '+field.key}));box.append(body);
  }
  return box;};
 const stepCard=(s,i,group)=>{
  const card=el('div',{className:'md-screen'+(s.deferred?' later':'')}),title=el('input',{value:s.label,placeholder:T.stepTitle});title.setAttribute('aria-label',T.stepTitle);title.addEventListener('input',()=>{s.label=title.value;save();});title.addEventListener('change',draw);
  const head=el('div',{className:'md-screen-head'},el('strong',{textContent:(s.deferred?T.section:T.screen)+' '+(i+1)}),title);
  if(group.length>1&&!s.fields.length)head.append(button('×',T.remove,()=>{steps.splice(steps.indexOf(s),1);changed();}));
  card.append(head);if(!s.fields.length)card.append(el('p',{className:'text-muted',textContent:T.empty}));s.fields.forEach((f)=>card.append(row(f,s)));
  card.append(button('+ '+T.addField,T.addField,()=>{const f={key:'q_'+Date.now().toString(36),type:'text',label:'',required:false};s.fields.push(f);open=f;changed();},'md-add'));return card;};
 function draw(){
  ui.replaceChildren();[false,true].forEach((deferred)=>{const group=steps.filter((s)=>s.deferred===deferred);if(deferred&&!later&&!group.length)return;
   const part=el('div',{className:'md-card-body'}),card=el('section',{className:'md-card'},el('header',{},el('h2',{textContent:deferred?T.later:T.now}),el('p',{textContent:deferred?T.laterHelp:T.nowHelp})),part);
   group.forEach((s,i)=>part.append(stepCard(s,i,group)));
   part.append(button('+ '+(deferred?T.addSection:T.addScreen),deferred?T.addSection:T.addScreen,()=>{steps.push({label:'',deferred,fields:[]});draw();},'md-add'));ui.append(card);});
  if(packs.length){const note=el('p',{className:'text-muted'}),part=el('div',{className:'md-card-body'});note.setAttribute('role','status');
   packs.forEach((p)=>part.append(button('+ '+p.label,p.label,()=>{const have=new Set(steps.flatMap((s)=>s.fields).map((f)=>f.key));let n=0;
    p.sections.forEach((s)=>{const fresh=s.fields.filter((f)=>!have.has(f.key)).map((f)=>({...f}));if(!fresh.length)return;n+=fresh.length;fresh.forEach((f)=>{have.add(f.key);(p.flags||[]).forEach((id)=>marked[id]&&marked[id].add(f.key));});
     const empty=steps.find((x)=>x.deferred===later&&!x.fields.length&&!x.label);if(empty){empty.label=s.label;empty.fields=fresh;}else steps.push({label:s.label,deferred:later,fields:fresh});});
    if(n)changed();const s=ui.querySelector('.md-pack-note');if(s)s.textContent=n?n+' · '+T.packDone:T.packNone;},'md-add')));
   note.classList.add('md-pack-note');part.append(note);ui.append(el('section',{className:'md-card'},el('header',{},el('h2',{textContent:T.packs}),el('p',{textContent:T.packsHelp})),part));}}
 try{read();draw();if(flags.length)save();}catch(e){form.querySelector('details').open=true;return;}
 area.addEventListener('change',()=>{try{read();draw();}catch(e){/* se avisa al guardar */}});
 // Identificador automático en los formularios nuevos.
 const slug=form.querySelector('[name=slug]'),title=form.querySelector('[name=title]');
 if(!slug.value)title.addEventListener('input',()=>{slug.value=title.value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'').slice(0,100);});
 form.addEventListener('invalid',(e)=>{const d=e.target.closest('details');if(d)d.open=true;},true);
});
