(() => {

 const el=(tag,text)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;return n;};

 const button=(name,click)=>{const n=el('button',name);n.type='button';n.onclick=click;return n;};

 window.openDigitalBoard=async({id,api,post,courseId,onDeleted})=>{

  let state=await api('/learning/boards/'+id),doc=structuredClone(state.document),page=0,dirty=false,saving=false,stroke=null,closed=false,conflict=false;

  const dialog=el('dialog'),heading=el('h2',state.title),status=el('p'),tools=el('div'),pages=el('select'),canvas=el('canvas'),ctx=canvas.getContext('2d');dialog.className='digital-board-dialog';canvas.width=1600;canvas.height=900;canvas.setAttribute('aria-label','Digital board drawing surface');pages.setAttribute('aria-label','Board page');status.setAttribute('role','status');tools.className='learning-actions';

  const color=el('input');color.type='color';color.value='#2447b2';color.setAttribute('aria-label','Ink color');const width=el('select');width.setAttribute('aria-label','Pen width');[2,4,8,16].forEach(v=>width.add(new Option(v+' px',v)));width.value=4;

  function message(value){status.textContent=value;}

  const backgrounds=new Map(),loadingBackgrounds=new Map();

  async function backgroundImage(backgroundId){if(!backgroundId)return null;if(backgrounds.has(backgroundId))return backgrounds.get(backgroundId);if(loadingBackgrounds.has(backgroundId))return loadingBackgrounds.get(backgroundId);const pending=(async()=>{const data=await api('/learning/boards/'+id+'/backgrounds/'+backgroundId);const image=new Image();image.src='data:image/png;base64,'+data.base64;await image.decode();if(!closed)backgrounds.set(backgroundId,image);return image;})();loadingBackgrounds.set(backgroundId,pending);try{return await pending;}finally{loadingBackgrounds.delete(backgroundId);}}

  function draw(){ctx.fillStyle='#ffffff';ctx.fillRect(0,0,1600,900);const bg=doc.pages[page].background_id;if(bg){const image=backgrounds.get(bg);if(image){const scale=Math.min(1600/image.width,900/image.height);ctx.drawImage(image,(1600-image.width*scale)/2,(900-image.height*scale)/2,image.width*scale,image.height*scale);}else if(!loadingBackgrounds.has(bg)){backgroundImage(bg).then(()=>{if(!closed&&doc.pages[page].background_id===bg)draw();}).catch(error=>message('Background unavailable: '+error.message));}}for(const s of [...doc.pages[page].strokes,...(stroke?[stroke]:[])]){ctx.strokeStyle=s.color;ctx.fillStyle=s.color;ctx.lineWidth=s.width;ctx.lineCap='round';ctx.lineJoin='round';ctx.beginPath();s.points.forEach(([x,y],i)=>i?ctx.lineTo(x*1600,y*900):ctx.moveTo(x*1600,y*900));ctx.stroke();if(s.points.length===1){ctx.beginPath();ctx.arc(s.points[0][0]*1600,s.points[0][1]*900,s.width/2,0,Math.PI*2);ctx.fill();}}}

  function options(){pages.replaceChildren();doc.pages.forEach((p,i)=>pages.add(new Option(p.title,i)));pages.value=page;draw();}

  const editable=()=>state.can_manage&&!saving&&!conflict;

  function changed(){dirty=true;message('Unsaved drawing. Saving automatically…');draw();}

  async function save(nextStatus){if(!state.can_manage||saving||stroke||conflict||(!dirty&&!nextStatus))return;saving=true;message('Saving board…');try{state=await post('/learning/boards/'+id,{revision:state.revision,document:doc,...(nextStatus?{status:nextStatus}:{})},'PUT');dirty=false;message('Saved · '+state.status+' · revision '+state.revision);}catch(e){if(/changed in another window/i.test(e.message))conflict=true;message(e.message+' Your drawing is still in this window.');}finally{saving=false;}}

  function download(blob,name){const url=URL.createObjectURL(blob),a=el('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);}

  const close=()=>{if(saving){message('Wait for the current save to finish.');return;}if(dirty&&!confirm('Discard unsaved board changes? Export JSON first if you want to keep them.'))return;dialog.close();};

  tools.append(pages,button('Export page PNG',async()=>{try{await backgroundImage(doc.pages[page].background_id);draw();canvas.toBlob(blob=>blob&&download(blob,'board-page-'+(page+1)+'.png'),'image/png');}catch(error){message('Export failed: '+error.message);}}),button('Export board JSON',()=>download(new Blob([JSON.stringify({format:'eduverse.board',version:1,title:state.title,document:doc})],{type:'application/json'}),'board.json')),button('Close board',close));

  const focusView=button('Focus board',()=>{const focused=dialog.classList.toggle('board-focus');focusView.textContent=focused?'Exit focus view':'Focus board';focusView.setAttribute('aria-pressed',String(focused));if(focused)dialog.querySelectorAll('details').forEach(item=>item.open=false);});focusView.setAttribute('aria-pressed','false');tools.append(focusView);
  pages.onchange=()=>{page=Number(pages.value);draw();};

  if(state.can_manage){tools.prepend(color,width);tools.append(button('Add page',()=>{if(!editable())return;if(doc.pages.length>=20){message('Maximum 20 pages.');return;}doc.pages.push({title:'Page '+(doc.pages.length+1),strokes:[]});page=doc.pages.length-1;changed();options();}),button('Undo stroke',()=>{if(editable()){doc.pages[page].strokes.pop();changed();}}),button('Clear page',()=>{if(editable()&&confirm('Clear all ink on this page?')){doc.pages[page].strokes=[];changed();}}),button('Save board',()=>save()),button('Start live board',()=>save('live')),button('End live board',()=>save('ended')),button('Publish saved board',()=>save('published')),button('Delete board',async()=>{if(saving||stroke)return;if(!confirm('Permanently delete this board, its pages, prepared backgrounds and any unsaved drawing? This cannot be undone.'))return;saving=true;try{await post('/learning/boards/'+id,{revision:state.revision},'DELETE');dirty=false;dialog.close();if(onDeleted)await onDeleted();}catch(error){message(error.message);}finally{saving=false;}}));}

  if(state.can_manage&&courseId){

   const backgroundTools=el('details'),choose=el('select'),pdfPage=el('input'),note=el('p');backgroundTools.className='digital-board-background';backgroundTools.append(el('summary','Image or PDF background'));choose.setAttribute('aria-label','Course background material');choose.add(new Option('Choose uploaded image or PDF',''));pdfPage.type='number';pdfPage.min=1;pdfPage.max=10;pdfPage.value=1;pdfPage.setAttribute('aria-label','PDF page number');

   let materialsLoaded=false;const load=async()=>{choose.replaceChildren(new Option('Choose uploaded image or PDF',''));for(let n=1;n<=4;n++){const result=await api('/learning/courses/'+courseId+'/assets?page='+n);for(const asset of result.data)if(asset.kind==='material'&&['image/png','application/pdf'].includes(asset.mime))choose.add(new Option(asset.name,asset.id));if(n*25>=result.meta.total)break;}materialsLoaded=true;note.textContent='Upload materials in Course materials and managed videos first. Applying a background keeps existing ink.';};

   backgroundTools.addEventListener('toggle',()=>{if(backgroundTools.open&&!materialsLoaded)load().catch(error=>note.textContent=error.message);});

   const materialLabel=el('label','Course material '),pageLabel=el('label','PDF page ');materialLabel.append(choose);pageLabel.append(pdfPage);backgroundTools.append(materialLabel,pageLabel,button('Refresh background materials',()=>load().catch(error=>note.textContent=error.message)),button('Apply background',async()=>{if(!editable()||stroke)return;if(!choose.value){note.textContent='Choose an uploaded course image or PDF.';return;}const target=page;saving=true;note.textContent='Preparing background…';try{const prepared=await post('/learning/boards/'+id+'/backgrounds',{asset_id:Number(choose.value),page_number:Number(pdfPage.value)});await backgroundImage(prepared.id);if(closed)return;doc.pages[target].background_id=prepared.id;changed();note.textContent='Background applied. Save or wait for autosave.';}catch(error){note.textContent=error.message;}finally{saving=false;}}),button('Remove background',()=>{if(editable()&&!stroke){delete doc.pages[page].background_id;changed();}}),note);

   dialog.append(backgroundTools);

  }

  dialog.append(heading,el('p',state.can_manage?'Draw with mouse, touch or pen. Pages save automatically. Learners can view live and published boards.':'Instructor board · read only. Live boards refresh every two seconds.'),tools,status,canvas);

  const session=el('details'),sessionTools=el('div');sessionTools.className='learning-actions';session.append(el('summary','Session and export actions'),sessionTools,el('p','Ended boards are hidden. JSON exports contain drawing data and background references; background images are included in PNG exports.'));for(const item of [...tools.children])if(['Export board JSON','Start live board','End live board','Publish saved board','Delete board'].includes(item.textContent))sessionTools.append(item);dialog.insertBefore(session,status);

  const backgroundPanel=dialog.querySelector('details');if(backgroundPanel)dialog.insertBefore(backgroundPanel,status);

  function point(e){const r=canvas.getBoundingClientRect();return [Math.max(0,Math.min(1,(e.clientX-r.left)/r.width)),Math.max(0,Math.min(1,(e.clientY-r.top)/r.height))];}

  canvas.onpointerdown=e=>{if(!editable()||e.button!==0||stroke)return;const total=doc.pages.reduce((n,p)=>n+p.strokes.length,0);if(total>=500){message('Maximum 500 strokes per board.');return;}e.preventDefault();canvas.setPointerCapture(e.pointerId);stroke={color:color.value,width:Number(width.value),points:[point(e)]};draw();};

  canvas.onpointermove=e=>{if(!stroke||!canvas.hasPointerCapture(e.pointerId))return;const p=point(e),last=stroke.points.at(-1);if(Math.hypot(p[0]-last[0],p[1]-last[1])<.001)return;if(stroke.points.length>=256)stroke.points=stroke.points.filter((_,i)=>i%2===0);stroke.points.push(p);draw();};

  canvas.onpointerup=e=>{if(!stroke||!canvas.hasPointerCapture(e.pointerId))return;doc.pages[page].strokes.push(stroke);stroke=null;canvas.releasePointerCapture(e.pointerId);changed();};canvas.onpointercancel=()=>{stroke=null;draw();};

  dialog.addEventListener('cancel',e=>{e.preventDefault();close();});const unload=e=>{if(dirty||saving){e.preventDefault();e.returnValue='';}};window.addEventListener('beforeunload',unload);

  const timer=setInterval(async()=>{if(closed||document.hidden||stroke||saving)return;if(state.can_manage){if(dirty)await save();return;}try{const latest=await api('/learning/boards/'+id);if(closed)return;state=latest;doc=structuredClone(state.document);page=Math.min(page,doc.pages.length-1);options();message('Updated · '+state.status);}catch(e){message(e.message);backgrounds.clear();doc={pages:[{title:'Unavailable',strokes:[]}]};page=0;options();}},2000);

  dialog.addEventListener('close',()=>{closed=true;backgrounds.clear();clearInterval(timer);window.removeEventListener('beforeunload',unload);dialog.remove();},{once:true});document.body.append(dialog);dialog.showModal();options();message('Saved · '+state.status+' · revision '+state.revision);

 };

})();

