(()=>{
 const message='Temporary testing site: PDF exports/uploads, video processing, automatic reminders and scheduled exam finalization are unavailable. Use sample data only.';
 const banner=document.createElement('aside');banner.setAttribute('role','note');banner.setAttribute('aria-label','Testing hosting limitations');banner.textContent=message;Object.assign(banner.style,{position:'relative',zIndex:'5',padding:'12px 18px',background:'#fff7df',color:'#5e4300',borderBottom:'1px solid #e6cf8a',fontFamily:'system-ui,sans-serif',fontSize:'14px',lineHeight:'1.5'});(document.querySelector('main')||document.body).prepend(banner);
 function mark(){for(const node of document.querySelectorAll('button,a,select option,input[value="pdf"]')){
  const pdf=node.tagName==='OPTION'?node.value==='pdf':node.tagName==='INPUT'?true:/\bPDF\b/i.test(node.textContent)||/[?&]format=pdf(?:&|$)|\.pdf(?:[?#]|$)/i.test(node.getAttribute('href')||'');
  if(!pdf||node.dataset.sharedDisabled)continue;node.dataset.sharedDisabled='1';node.title='PDF is disabled on this temporary testing host.';
  if('disabled' in node)node.disabled=true;node.setAttribute('aria-disabled','true');
  if(node.tagName==='A')node.addEventListener('click',e=>e.preventDefault());
  if(node.tagName==='OPTION'&&node.selected){const select=node.parentElement;const choice=Array.from(select.options).find(o=>!o.disabled);if(choice){select.value=choice.value;select.dispatchEvent(new Event('change',{bubbles:true}));}}
 }}
 mark();new MutationObserver(mark).observe(document.body,{childList:true,subtree:true});
})();
