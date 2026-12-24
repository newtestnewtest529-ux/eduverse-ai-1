import {useEffect,useRef,useState} from 'react';

// Pointer events keep mouse, pen and touch behavior consistent, including embedded browsers.
export function useFormDrag(options){
  const latest=useRef(options);latest.current=options;
  const gesture=useRef(null),native=useRef(null),point=useRef(null),target=useRef(null),skip=useRef(0);
  const [active,setActive]=useState(null),[position,setPosition]=useState(null),[dropIndex,setDropIndex]=useState(null),[announcement,setAnnouncement]=useState('');
  function setTarget(index){if(target.current!==index){target.current=index;setDropIndex(index);}}
  function hit(x,y){
    const canvas=latest.current.canvasRef.current;if(!canvas?.isConnected)return null;
    const element=document.elementFromPoint(x,y);if(!element||!canvas.contains(element))return null;
    const slot=element.closest('[data-df-insert]');if(slot)return Number(slot.dataset.dfInsert);
    const row=element.closest('[data-df-position]');if(row){const rect=row.getBoundingClientRect(),index=Number(row.dataset.dfPosition),payload=gesture.current?.payload||native.current,from=payload?.id?latest.current.fields.findIndex(field=>field.id===payload.id):-1;const ratio=from>index?.65:from>=0&&from<index?.35:.45;return index+(y>=rect.top+rect.height*ratio?1:0);}
    for(const field of canvas.querySelectorAll('[data-df-position]'))if(y<field.getBoundingClientRect().top)return Number(field.dataset.dfPosition);
    return latest.current.fields.length;
  }
  function locate(x,y){point.current={x,y};setTarget(hit(x,y));}
  function clear(){
    const state=gesture.current;gesture.current=null;native.current=null;point.current=null;
    if(state)try{state.source.releasePointerCapture(state.id);}catch{}
    document.body.classList.remove('df-pointer-dragging');setTarget(null);setActive(null);setPosition(null);
  }
  function cancel(){if(gesture.current?.moved||native.current){skip.current=performance.now()+350;setAnnouncement('Drag cancelled. The form was not changed.');}clear();}
  function commit(payload,index){
    if(!payload||latest.current.disabled||index===null||!Number.isInteger(index))return;
    if(payload.id){const from=latest.current.fields.findIndex(field=>field.id===payload.id),to=Math.max(0,Math.min(index>from?index-1:index,latest.current.fields.length-1));if(from>=0&&from===to){setAnnouncement('Field is already at this position.');return;}}
    const okay=payload.type?latest.current.onInsert(payload.type,index):latest.current.onReorder(payload.id,index);
    setAnnouncement(okay===false?'Field change was not applied. Review the validation message.':payload.type?'Field added. Edit its label in Field properties.':'Field order updated.');
  }
  function down(event,payload,row=false){
    if(latest.current.disabled||event.currentTarget.disabled||event.button!==0||event.isPrimary===false||gesture.current)return;
    if(row){const control=event.target.closest('button,input,textarea,select,a');if(event.pointerType!=='mouse'||control&&!control.classList.contains('df-field-select'))return;}
    skip.current=0;event.stopPropagation();gesture.current={payload,id:event.pointerId,x:event.clientX,y:event.clientY,moved:false,source:event.currentTarget};
  }
  function move(event){
    const state=gesture.current;if(!state||state.id!==event.pointerId)return;
    if(!state.moved&&Math.hypot(event.clientX-state.x,event.clientY-state.y)<8)return;
    if(!state.moved){state.moved=true;try{state.source.setPointerCapture(state.id);}catch{}setActive(state.payload);document.body.classList.add('df-pointer-dragging');window.getSelection()?.removeAllRanges();setAnnouncement('Drag to a highlighted position. Hold near a page edge to scroll. Escape cancels.');}
    if(event.cancelable)event.preventDefault();locate(event.clientX,event.clientY);setPosition({x:event.clientX,y:event.clientY});
  }
  function up(event){
    const state=gesture.current;if(!state||state.id!==event.pointerId)return;
    if(state.moved){if(event.cancelable)event.preventDefault();skip.current=performance.now()+350;commit(state.payload,hit(event.clientX,event.clientY));}
    clear();
  }
  function clickCapture(event){if(event.detail!==0&&performance.now()<skip.current){event.preventDefault();event.stopPropagation();}}
  function read(event){
    if(native.current)return native.current;
    const type=event.dataTransfer?.getData('application/x-eduverse-field-type');if(type)return {type};
    const plain=event.dataTransfer?.getData('text/plain')||'';if(plain.startsWith('eduverse:new:'))return {type:plain.slice(13)};
    const id=event.dataTransfer?.getData('application/x-eduverse-field-id')||plain;return latest.current.fields.some(field=>field.id===id)?{id}:null;
  }
  function start(event,payload){
    if(latest.current.disabled||gesture.current){event.preventDefault();return;}
    native.current=payload;event.stopPropagation();event.dataTransfer.effectAllowed=payload.type?'copy':'move';event.dataTransfer.setData(payload.type?'application/x-eduverse-field-type':'application/x-eduverse-field-id',payload.type||payload.id);event.dataTransfer.setData('text/plain',payload.type?'eduverse:new:'+payload.type:payload.id);setActive(payload);
  }
  function over(event,index=null){event.preventDefault();event.stopPropagation();event.dataTransfer.dropEffect=native.current?.type?'copy':'move';locate(event.clientX,event.clientY);if(index!==null)setTarget(index);}
  function drop(event,index=null){event.preventDefault();event.stopPropagation();commit(read(event),index??hit(event.clientX,event.clientY));clear();}
  useEffect(()=>{
    const key=event=>{if(event.key==='Escape'&&(gesture.current||native.current)){event.preventDefault();cancel();}};
    const pointerCancel=event=>{if(gesture.current?.id===event.pointerId)cancel();};const hidden=()=>{if(document.hidden)cancel();};
    window.addEventListener('pointermove',move,{passive:false});window.addEventListener('pointerup',up,{passive:false});window.addEventListener('pointercancel',pointerCancel);window.addEventListener('keydown',key);window.addEventListener('blur',cancel);document.addEventListener('visibilitychange',hidden);
    return()=>{window.removeEventListener('pointermove',move);window.removeEventListener('pointerup',up);window.removeEventListener('pointercancel',pointerCancel);window.removeEventListener('keydown',key);window.removeEventListener('blur',cancel);document.removeEventListener('visibilitychange',hidden);const state=gesture.current;gesture.current=null;if(state)try{state.source.releasePointerCapture(state.id);}catch{}document.body.classList.remove('df-pointer-dragging');};
  },[]);
  useEffect(()=>{
    if(!active)return;let frame;
    function scroll(){
      const canvas=latest.current.canvasRef.current,p=point.current;
      if(canvas&&p){
        const rect=canvas.getBoundingClientRect(),top=Math.max(0,rect.top),bottom=Math.min(innerHeight,rect.bottom);let scrolled=false;
        if(p.x>=rect.left&&p.x<=rect.right&&p.y>=top&&p.y<=bottom){const delta=p.y<top+44?-12:p.y>bottom-44?12:0;if(delta){const old=canvas.scrollTop;canvas.scrollTop+=delta;scrolled=canvas.scrollTop!==old;}}
        if(!scrolled){const delta=p.y<64?-14:p.y>innerHeight-64?14:0;if(delta)window.scrollBy(0,delta);}
        setTarget(hit(p.x,p.y));
      }
      frame=requestAnimationFrame(scroll);
    }
    frame=requestAnimationFrame(scroll);return()=>cancelAnimationFrame(frame);
  },[active]);
  const pointerProps=(payload,row=false)=>({draggable:false,onPointerDown:event=>down(event,payload,row),onKeyDown:()=>{skip.current=0;},onClickCapture:clickCapture,onDragStart:event=>start(event,payload),onDragEnd:clear});
  return {active,position,dropIndex,announcement,skipClick:()=>performance.now()<skip.current,
    paletteProps:type=>({...pointerProps({type}),'data-df-drag-type':type}),
    rowProps:(id,index)=>({...pointerProps({id},true),'data-df-position':index,onDragOver:event=>over(event),onDrop:event=>drop(event)}),
    handleProps:id=>pointerProps({id}),
    zoneProps:index=>({'data-df-insert':index,onDragOver:event=>over(event,index),onDrop:event=>drop(event,index)}),
    canvasProps:{onDragOver:event=>over(event),onDrop:event=>drop(event)}
  };
}
