(function(){
 const input=document.getElementById("category-search"), list=document.getElementById("category-suggestions"), count=document.getElementById("category-search-count"), empty=document.getElementById("category-no-results");
 const rows=Array.from(document.querySelectorAll("#category-search-rows tr[data-category]"));
 const entries=rows.map(row=>({row,name:row.dataset.category,detail:row.cells[2].textContent}));
 let options=[], active=-1, selected=null;
 const norm=s=>s.trim().toLocaleLowerCase();
 function close(){list.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');active=-1;}
 function filter(){const q=norm(input.value); let visible=0; const matches=[];
 entries.forEach(entry=>{const match=selected?entry===selected: norm(entry.name).includes(q)||false;
 entry.row.hidden=!match;entry.row.style.display=match?'table-row':'none';if(match){matches.push(entry);visible++;entry.row.cells[0].textContent=visible;}});
 empty.hidden=visible!==0;empty.style.display=visible===0?'table-row':'none';count.textContent='Showing '+visible+' of '+entries.length+' '+"categories";return matches;}
 function highlight(parent,value,q){const i=norm(value).indexOf(q);if(i<0||!q){parent.textContent=value;return;}parent.append(document.createTextNode(value.slice(0,i)));const b=document.createElement('strong');b.textContent=value.slice(i,i+q.length);parent.append(b,document.createTextNode(value.slice(i+q.length)));}
 function choose(entry){selected=entry;input.value=entry.name;filter();close();}
 function render(){const q=norm(input.value), matches=filter();list.replaceChildren();options=[];active=-1;input.removeAttribute('aria-activedescendant');if(!q||selected){close();return;}
 matches.sort((a,b)=>Number(norm(b.name).startsWith(q))-Number(norm(a.name).startsWith(q))||a.name.localeCompare(b.name));
 matches.forEach((entry,i)=>{const btn=document.createElement('button');btn.type='button';btn.id="category-suggestions"+'-'+i;btn.setAttribute('role','option');btn.setAttribute('aria-selected','false');btn.tabIndex=-1;const label=document.createElement('span');highlight(label,entry.name,q);btn.append(label);if(entry.detail){const detail=document.createElement('small');highlight(detail,entry.detail,q);btn.append(detail);}btn.addEventListener('mousedown',e=>e.preventDefault());btn.addEventListener('click',()=>choose(entry));list.append(btn);options.push({btn,entry});});
 if(!options.length){const msg=document.createElement('div');msg.className='sw-empty';msg.textContent='No matching '+"categories"+' found.';list.append(msg);}
 list.hidden=false;input.setAttribute('aria-expanded','true');}
 input.addEventListener('input',()=>{selected=null;render();});input.addEventListener('focus',render);
 input.addEventListener('keydown',e=>{if(e.key==='Escape'){close();return;}if(e.key==='Tab'){close();return;}if(e.key==='ArrowDown'||e.key==='ArrowUp'){if(list.hidden){selected=null;render();}if(!options.length)return;e.preventDefault();active=active<0?(e.key==='ArrowDown'?0:options.length-1):(active+(e.key==='ArrowDown'?1:-1)+options.length)%options.length;options.forEach((o,i)=>o.btn.setAttribute('aria-selected',String(i===active)));input.setAttribute('aria-activedescendant',options[active].btn.id);options[active].btn.scrollIntoView({block:'nearest'});}else if(e.key==='Enter'&&!list.hidden&&active>=0){e.preventDefault();choose(options[active].entry);}});
 input.addEventListener('blur',close);document.addEventListener('pointerdown',e=>{if(!input.parentElement.contains(e.target))close();});filter();
})();
