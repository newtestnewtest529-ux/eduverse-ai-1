import React, { useEffect, useId, useState, useMemo, useRef } from 'react';
import { createRoot } from 'react-dom/client';

export const roles = ['organization_owner','platform_admin','teacher','student','guardian','parent','accountant','librarian'];
export const types = ['text','textarea','email','phone','url','number','currency','date','time','datetime','select','multiselect','radio','checkbox','upload','reference','repeatable'];
export const api = (...args) => window.portalLegacy.api(...args);
const identity = () => window.portalIdentity;
function condition(rule, values) { const value = values[rule?.field]; return !rule || ((value === '' || (Array.isArray(value) && !value.length) ? null : value ?? null) === rule.equals); }
export function canShow(field, values, role=identity().role) { return (field.viewRoles || roles).includes(role) && condition(field.visibleWhen, values); }
function normalized(fields,values){return Object.fromEntries(fields.map(field=>{let value=values[field.id]??field.default;if(value===''||(Array.isArray(value)&&!value.length))value=undefined;if(value!==undefined&&value!==null){if(['number','currency'].includes(field.type))value=String(value);if(field.type==='reference')value=Number(value);}return[field.id,value];}));}
export function cleanValues(fields, values, role=identity().role) {
  const result = {};
  for (const field of fields) {
    const all = normalized(fields,values);
    if (!canShow(field,all,role) || !(field.editRoles || roles).includes(role)) continue;
    const value = all[field.id];
    if (value !== undefined && value !== '') result[field.id] = field.type === 'repeatable' ? value.map(row => cleanValues(field.fields,row,role)) : value;
  }
  return result;
}
async function fileRequest(path, options = {}) {
  const response = await fetch('/api/v1' + path, { ...options, headers: { Authorization: 'Bearer ' + window.portalLegacy.token, 'X-Tenant-Slug': window.portalLegacy.tenant } });
  if (!response.ok) { const body = await response.json().catch(()=>({})); throw new Error(body.messages?.error || body.error?.message || 'File request failed.'); }
  return response;
}
function UploadedFile({ id, remove, disabled }) {
  const [metadata,setMetadata] = useState(null), [error,setError] = useState('');
  useEffect(()=>{let active=true;api('/forms/files/'+id+'/info').then(value=>{if(active)setMetadata(value);}).catch(failure=>{if(active)setError(failure.message);});return()=>{active=false;};},[id]);
  async function download() { try { const response=await fileRequest('/forms/files/'+id);const url=URL.createObjectURL(await response.blob());const link=document.createElement('a');link.href=url;link.download=metadata?.name||'form-file';link.click();setTimeout(()=>URL.revokeObjectURL(url),10000); } catch(failure){setError(failure.message);} }
  return <div className="df-file"><button type="button" onClick={download}>Download {metadata?.name || 'file '+id}</button>{!disabled && <button type="button" onClick={remove}>Remove from form</button>}{metadata && <small>{metadata.processing} · {Math.ceil(metadata.bytes/1024)} KB</small>}{error && <span role="alert">{error}</span>}</div>;
}
function PreviewUpload({field,value=[],onChange,disabled,onBusy,required}){
  const [error,setError]=useState('');
  const urls=useMemo(()=>value.map(file=>({file,url:URL.createObjectURL(file)})),[value]);
  useEffect(()=>()=>{urls.forEach(item=>URL.revokeObjectURL(item.url));},[urls]);
  const mime={png:'image/png',jpeg:'image/jpeg',webp:'image/webp',pdf:'application/pdf',txt:'text/plain'};
  async function choose(event){const files=[...event.target.files];event.target.value='';setError('');if(files.length+value.length>(field.upload.maxFiles||1)){setError('Choose up to '+(field.upload.maxFiles||1)+' files.');return;}onBusy?.(true);try{for(const file of files){let extension=file.name.split('.').pop().toLowerCase();if(extension==='jpg')extension='jpeg';if(!field.upload.types.includes(extension)||!(file.type===mime[extension]||(!file.type&&extension==='txt')))throw new Error('Choose a permitted file type: '+field.upload.types.join(', '));if(!file.size||file.size>(field.upload.maxMb||4)*1024*1024)throw new Error('Choose a nonempty file up to '+(field.upload.maxMb||4)+' MB.');if(file.type.startsWith('image/')){const url=URL.createObjectURL(file);try{const image=new Image();image.src=url;await image.decode();if(image.naturalWidth>4096||image.naturalHeight>4096||image.naturalWidth*image.naturalHeight>8000000)throw new Error('Images must fit 4096 pixels per side and 8 megapixels.');}finally{URL.revokeObjectURL(url);}}if(extension==='pdf'&&(await file.slice(0,5).text())!=='%PDF-')throw new Error('Choose a PDF with valid file contents.');if(extension==='txt'){let text;try{text=new TextDecoder('utf-8',{fatal:true}).decode(await file.arrayBuffer());}catch{throw new Error('Choose a UTF-8 text file.');}if(/[\x00-\x08\x0b\x0c\x0e-\x1f]/.test(text))throw new Error('Choose plain text without binary data.');}}onChange([...value,...files]);}catch(failure){setError(failure.message||'The image could not be read.');}finally{onBusy?.(false);}}
  return <div className="df-preview-upload">{urls.map(({file,url},index)=><div className="df-preview-file" key={index}>{file.type.startsWith('image/')&&<img src={url} alt={'Selected preview: '+file.name}/>}<div><strong>{file.name}</strong><small>{Math.ceil(file.size/1024)} KB selected locally</small><a href={url} download={file.name}>Download sample</a>{!disabled&&<button type="button" onClick={()=>onChange(value.filter((_,i)=>i!==index))}>Remove {file.name}</button>}</div></div>)}{!disabled&&<label>Choose files for {field.label}<input type="file" multiple={(field.upload.maxFiles||1)>1} required={required&&!value.length} accept={field.upload.types.map(type=>mime[type]).join(',')} onChange={choose}/></label>}<small>{field.upload.types.join(', ')} | {field.upload.maxMb||4} MB per file | up to {field.upload.maxFiles||1} files. Images will be fitted within {field.upload.imageWidth||1200} x {field.upload.imageHeight||1200} pixels on live submission.</small>{error&&<p role="alert">{error}</p>}</div>;
}
function Upload({ field,value=[],onChange,formId,entryId,disabled,onBusy,required }) {
  const [error,setError]=useState(''),[pending,setPending]=useState(false);
  async function upload(event){
    const files=[...event.target.files];event.target.value='';setError('');
    if(value.length+files.length>(field.upload.maxFiles||1)){setError('This field accepts up to '+(field.upload.maxFiles||1)+' files.');return;}
    setPending(true);onBusy?.(true);const added=[];
    try{for(const file of files){const data=new FormData();data.append('file',file);data.append('field_id',field.id);if(entryId)data.append('entry_id',entryId);const response=await fileRequest('/forms/'+formId+'/files',{method:'POST',body:data});added.push((await response.json()).id);}onChange([...value,...added]);}
    catch(failure){if(added.length)onChange([...value,...added]);setError(failure.message);}finally{setPending(false);onBusy?.(false);}
  }
  const accepted={png:'image/png',jpeg:'image/jpeg',webp:'image/webp',pdf:'application/pdf',txt:'text/plain'};
  return <div>{value.map(id=><UploadedFile key={id} id={id} disabled={disabled||pending} remove={()=>onChange(value.filter(item=>item!==id))}/>)}{!disabled && <label>Choose files for {field.label}<input type="file" required={required&&!value.length} disabled={pending} multiple={(field.upload.maxFiles||1)>1} accept={field.upload.types.map(type=>accepted[type]).join(',')} onChange={upload}/></label>}<small>{field.upload.types.join(', ')} · {field.upload.maxMb||4} MB per file · up to {field.upload.maxFiles||1} files. PDFs are rebuilt as image-only documents; originals and selectable text are not retained.{field.upload.requireScan?' Antivirus scanning is required.':''}</small>{pending&&<p role="status">Validating and processing upload…</p>}{error&&<p role="alert">{error}</p>}</div>;
}
function Reference({field,value,onChange,disabled}){
  const [search,setSearch]=useState(''),[items,setItems]=useState([]),[error,setError]=useState('');
  useEffect(()=>{let active=true;const timer=setTimeout(()=>api('/forms/lookups/'+field.lookup+'?search='+encodeURIComponent(search)).then(result=>{if(active){setItems(result.data);setError('');}}).catch(failure=>{if(active)setError(failure.message);}),200);return()=>{active=false;clearTimeout(timer);};},[search,field.lookup]);
  return <div><input aria-label={'Search '+field.label} type="search" value={search} onChange={event=>setSearch(event.target.value)} disabled={disabled} placeholder="Search permitted records"/><select aria-label={field.label} value={value??''} onChange={event=>onChange(event.target.value)} disabled={disabled}><option value="">Choose…</option>{value&&!items.some(item=>String(item.id)===String(value))&&<option value={value}>Selected record #{value}</option>}{items.map(item=><option key={item.id} value={item.id}>{item.label}</option>)}</select><small>Up to 50 permitted matches. Search to narrow the list.</small>{error&&<p role="alert">{error}</p>}</div>;
}
export function DynamicFields({ schema,values={},onChange,formId,entryId,onBusy,prefix='',preview=false,role=identity().role,readOnly=false, sectionId=null }) {
  const generated=useId();const all=normalized(schema.fields,values),latest=useRef(values);latest.current=values;
  const set=(id,value)=>{const next={...latest.current,[id]:value};latest.current=next;onChange(next);};
  function control(field){
    const value=all[field.id],disabled=readOnly||!(field.editRoles||roles).includes(role);
    const required=!!field.required||(field.requiredWhen&&condition(field.requiredWhen,all));
    const props={id:generated+prefix+field.id,'aria-label':field.label,'aria-describedby':field.help?generated+prefix+field.id+'-help':undefined,disabled,required,placeholder:field.placeholder||'',value:value??'',onChange:event=>set(field.id,event.target.value)};
    if(field.type==='repeatable'){const rows=value||[];return <div>{rows.map((row,index)=><fieldset key={index}><legend>{field.label} {index+1}</legend><DynamicFields schema={{fields:field.fields,sections:[{id:'nested',title:''}]}} values={row} onChange={updated=>set(field.id,rows.map((item,i)=>i===index?updated:item))} formId={formId} entryId={entryId} onBusy={onBusy} prefix={prefix+field.id+index} preview={preview} role={role} readOnly={disabled}/>{!disabled&&<button type="button" onClick={()=>set(field.id,rows.filter((_,i)=>i!==index))}>Remove row {index+1}</button>}</fieldset>)}{!disabled&&<button type="button" disabled={rows.length>=(field.maxRows||5)} onClick={()=>set(field.id,[...rows,{}])}>Add {field.label} row</button>}</div>;}
    if(field.type==='upload')return preview?<PreviewUpload field={field} value={value} onChange={updated=>set(field.id,updated)} disabled={disabled} onBusy={onBusy} required={required}/>:<Upload field={field} value={value} onChange={updated=>set(field.id,updated)} disabled={disabled} formId={formId} entryId={entryId} onBusy={onBusy} required={required}/>;
    if(field.type==='reference')return preview?<select {...props}><option value="">Choose a sample record</option><option value="1">Sample {field.lookup==='learners'?'learner':field.lookup==='programs'?'program':'batch'}</option></select>:<Reference field={field} value={value} onChange={updated=>set(field.id,updated)} disabled={disabled}/>;
    if(field.type==='checkbox')return <input {...props} type="checkbox" value={undefined} checked={!!value} onChange={event=>set(field.id,event.target.checked)}/>;
    if(field.type==='textarea')return <textarea {...props} minLength={field.minLength} maxLength={field.maxLength??16000}/>;
    if(field.type==='select'||field.type==='multiselect')return <select {...props} multiple={field.type==='multiselect'} value={value??(field.type==='multiselect'?[]:'')} onChange={event=>set(field.id,field.type==='multiselect'?[...event.target.selectedOptions].map(option=>option.value):event.target.value)}>{field.type==='select'&&<option value="">Choose…</option>}{field.options.map(option=><option key={option.value} value={option.value}>{option.label}</option>)}</select>;
    if(field.type==='radio')return <fieldset><legend>{field.label}</legend>{field.options.map(option=><label key={option.value}><input type="radio" name={'dynamic_'+generated+prefix+field.id} value={option.value} checked={value===option.value} required={required} disabled={disabled} onChange={()=>set(field.id,option.value)}/>{option.label}</label>)}</fieldset>;
    const inputType={text:'text',email:'email',phone:'tel',url:'url',number:'number',currency:'number',date:'date',time:'time',datetime:'datetime-local'}[field.type]||'text';
    return <input {...props} type={inputType} min={field.min} max={field.max} step={field.type==='currency'?'0.01':field.type==='number'?'any':undefined} minLength={field.minLength} maxLength={field.maxLength??2000}/>;
  }
  const sections=schema.sections?.length?schema.sections:[{id:'nested',title:''}];
  return <div className="df-fields">{sections.filter(section=>sectionId===null||section.id===sectionId).map(section=><section key={section.id} className="df-section">{section.title&&<h3>{section.title}</h3>}{section.description&&<p>{section.description}</p>}<div className="df-field-grid">{schema.fields.filter(field=>(!field.section||field.section===section.id)&&canShow(field,all,role)).map(field=><div key={field.id} className={'df-field df-width-'+(field.width||'full')}><label htmlFor={generated+prefix+field.id}>{field.label}{(field.required||(field.requiredWhen&&condition(field.requiredWhen,all)))?' *':''}{!(field.editRoles||roles).includes(role)?' (read only)':''}</label>{control(field)}{field.help&&<small id={generated+prefix+field.id+'-help'}>{field.help}</small>}</div>)}</div></section>)}</div>;
}

export function previewMissing(fields,values,role,allFields=fields){const all=normalized(allFields,values),missing=[];for(const field of fields){if(!canShow(field,all,role))continue;const value=all[field.id],required=field.required||(field.requiredWhen&&condition(field.requiredWhen,all));if(required&&(value===undefined||value===null||value===''||Array.isArray(value)&&!value.length||field.type==='checkbox'&&value===false))missing.push(field.label);if(field.type==='repeatable'&&Array.isArray(value))value.forEach((row,index)=>missing.push(...previewMissing(field.fields,row,role).map(label=>field.label+' '+(index+1)+': '+label)));}return missing;}

function Extensions({forms,hostForm,onBusy}){
  const [values,setValues]=useState(()=>Object.fromEntries(forms.filter(form=>String(hostForm.dynamicSeed?.[form.id]?.version_id)===String(form.version_id)).map(form=>[form.id,hostForm.dynamicSeed[form.id].data])));
  hostForm.dynamicPayload=()=>Object.fromEntries(forms.map(form=>[form.id,{version_id:form.version_id,data:cleanValues(form.definition.fields,values[form.id]||{})}]));
  return <div className="df-extension"><h3>Additional information</h3>{forms.map(form=><section key={form.id}><h4>{form.title}</h4><DynamicFields schema={form.definition} values={values[form.id]||{}} onChange={data=>setValues({...values,[form.id]:data})} formId={form.id} onBusy={onBusy}/></section>)}</div>;
}
const roots=new WeakMap();
export function installFormExtensions(){
  if(window.dynamicFormExtensionsInstalled)return;window.dynamicFormExtensionsInstalled=true;
  function context(form){const names=[...form.elements].map(element=>element.name);if(names.includes('applicant_name'))return'admission';if(form.id==='recordForm'&&names.includes('student_number')&&names.includes('email'))return'learner';if(form.id==='recordForm'&&names.includes('title')&&names.includes('status'))return'course';if(names.includes('class_id')&&names.includes('capacity'))return'batch';if(form.id==='fees-form'&&names.includes('issued_on')&&names.includes('currency'))return'invoice';return null;}
  async function prepare(form){
    const kind=context(form),generation=(form.dynamicGeneration||0)+1;form.dynamicGeneration=generation;form.dynamicContext=kind;form.dynamicPayload=()=>({});
    if(form.dynamicLoading){const submit=form.querySelector('[type=submit]');if(submit)submit.disabled=false;form.dynamicLoading=false;}
    roots.get(form)?.unmount();roots.delete(form);form.querySelector('.df-extension-host')?.remove();if(!kind)return;
    const host=document.createElement('div');host.className='df-extension-host';form.querySelector('[type=submit]')?.before(host);const submit=form.querySelector('[type=submit]');form.dynamicLoading=true;if(submit)submit.disabled=true;
    try{const result=await api('/forms?context='+kind);if(!form.closest('dialog')?.open||form.dynamicGeneration!==generation)return;if(result.meta.total>25)throw new Error('This record has too many supplemental forms. Ask an administrator to consolidate them.');if(result.data.length){const root=createRoot(host);roots.set(form,root);root.render(<Extensions forms={result.data} hostForm={form} onBusy={busy=>{if(submit)submit.disabled=busy;}}/>);await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));}}
    catch(error){if(form.dynamicGeneration===generation){host.textContent='Additional fields could not load: '+error.message;form.dynamicError=error.message;throw error;}}
    finally{if(form.dynamicGeneration===generation){form.dynamicLoading=false;if(submit)submit.disabled=false;}}
  }
  window.refreshSupplementalFields=form=>{form.dynamicError='';form.dynamicReady=prepare(form);form.dynamicReady.catch(()=>{});return form.dynamicReady;};
  new MutationObserver(records=>{for(const record of records)if(record.target instanceof HTMLDialogElement&&record.attributeName==='open'&&record.target.open){const form=record.target.querySelector('form');if(form){form.dynamicError='';form.dynamicReady=prepare(form);form.dynamicReady.catch(()=>{});}}}).observe(document.body,{subtree:true,attributes:true,attributeFilter:['open']});
  window.mountSupplementalFields=async(host,kind,onBusy=()=>{})=>{
    const hostForm={};let disposed=false;let busy=false;let uploadCount=0;let root;
    onBusy(true);
    try{
      const first=await api('/forms?context='+encodeURIComponent(kind));const forms=[...first.data];
      for(let page=2;page<=Math.ceil(first.meta.total/25);page++)forms.push(...(await api('/forms?context='+encodeURIComponent(kind)+'&page='+page)).data);
      if(host.isConnected&&forms.length){root=createRoot(host);root.render(<Extensions forms={forms} hostForm={hostForm} onBusy={value=>{uploadCount=Math.max(0,uploadCount+(value?1:-1));busy=uploadCount>0;onBusy(busy);}}/>);await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));}
      return {collect:()=>{if(disposed||busy)throw new Error('Wait for additional fields to finish uploading.');return hostForm.dynamicPayload?.()||{};},dispose:()=>{if(disposed)return;disposed=true;root?.unmount();host.replaceChildren();}};
    }finally{onBusy(false);}
  };
  window.collectDynamicFormData=async (kind,body)=>{if(Object.prototype.hasOwnProperty.call(body,'custom_forms'))return body;const form=[...document.querySelectorAll('dialog[open] form')].find(form=>form.dynamicContext===kind);if(!form)return body;await form.dynamicReady;if(form.dynamicError)throw new Error(form.dynamicError);const result={...body};for(const key of Object.keys(result))if(key.startsWith('dynamic_'))delete result[key];result.custom_forms=form.dynamicPayload?.()||{};return result;};
}
