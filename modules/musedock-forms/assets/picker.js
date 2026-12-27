/* Lista larga con varias respuestas: se elige de una en una y quedan como etiquetas. Sin JavaScript se ve la lista normal. */
document.querySelectorAll('.md-picker').forEach((box)=>{
 const list=box.querySelector('select[multiple]');if(!list)return;
 const add=document.createElement('select'),chips=document.createElement('div'),label=box.dataset.label,needed=list.required;
 chips.className='md-chips';chips.setAttribute('aria-live','polite');list.hidden=true;list.required=false;add.id=list.id;list.removeAttribute('id');
 const draw=()=>{chips.replaceChildren();add.replaceChildren(new Option(box.dataset.add,''));
  [...list.options].forEach((o)=>{if(!o.selected){add.append(new Option(o.text,o.value));return;}
   const b=document.createElement('button');b.type='button';b.className='md-chip';b.textContent=o.text+' ×';b.setAttribute('aria-label',box.dataset.remove+' '+o.text);b.addEventListener('click',()=>{o.selected=false;draw();add.focus();});chips.append(b);});
  add.setCustomValidity(needed&&!list.selectedOptions.length?box.dataset.choose:'');};
 add.addEventListener('change',()=>{const o=[...list.options].find((x)=>x.value===add.value);if(o)o.selected=true;draw();});
 if(label)add.setAttribute('aria-label',label);
 box.append(chips,add);draw();
});
