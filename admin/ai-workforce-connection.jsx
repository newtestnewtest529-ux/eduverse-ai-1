import React,{useEffect,useState} from 'react';

export default function CentralConnections({api}){
 const [term,setTerm]=useState(''),[search,setSearch]=useState(''),[page,setPage]=useState(1),[rows,setRows]=useState(null);
 const [tenant,setTenant]=useState(null),[status,setStatus]=useState(null),[code,setCode]=useState(''),[busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState(''),[refresh,setRefresh]=useState(0);
 useEffect(()=>{let current=true;setRows(null);
  api('/platform/ai/workspaces?page='+page+'&search='+encodeURIComponent(search)).then(r=>{if(current)setRows(r);}).catch(()=>{if(current)setError('Could not load institutions.');});
  return()=>{current=false;};
 },[api,page,search]);
 useEffect(()=>{let current=true;setStatus(null);setCode('');
  if(tenant)api('/platform/ai/workspaces/'+tenant+'/central').then(r=>{if(current)setStatus(r);}).catch(()=>{if(current)setError('Could not load the central connection. Check the database migration.');});
  return()=>{current=false;};
 },[api,tenant,refresh]);
 async function action(name,body){
  if(busy||!tenant)return;
  setBusy(true);setError('');setNotice('');setCode('');
  try{
   const r=await api('/platform/ai/workspaces/'+tenant+'/central/'+name,'POST',body);
   setStatus(r);
   setNotice(name==='pair'?'Credential verified and stored securely. Review connection status below.':name==='activate'?'Central link activated. Enforcement still depends on the global switch.':'Central link paused.');
  }catch(e){setError(name==='pair'?'Pairing could not be completed. Check the institution reference, expiry, central workspace and existing encryption setup. If the code was consumed, revoke any unused installation in Workforce and generate a new code.':e.message);setRefresh(n=>n+1);}
  finally{setBusy(false);}
 }
 return <div className="aic-grid">
  <section className="aic-card">
   <h3>Choose an institution</h3>
   <form className="aic-search" onSubmit={e=>{e.preventDefault();setPage(1);setSearch(term);}}>
    <label>Find an institute<input type="search" value={term} maxLength={100} onChange={e=>setTerm(e.target.value)} placeholder="Name or workspace slug"/></label><button disabled={busy} type="submit">Search</button>
   </form>
   {!rows?<p role="status">Loading institutions…</p>:<ul className="aic-workspaces">{rows.data.map(row=><li key={row.id}><div><strong>{row.name}</strong><small>{row.slug} · ID {row.id}</small></div><button disabled={busy} aria-pressed={String(row.id)===tenant} onClick={()=>{setTenant(String(row.id));setError('');setNotice('');}}>Select</button></li>)}</ul>}
   {rows?.data.length===0&&<p>No matching institutions.</p>}
   <div className="aic-actions"><button disabled={busy||page===1} onClick={()=>setPage(p=>p-1)}>Previous</button><button disabled={busy||!rows?.has_more} onClick={()=>setPage(p=>p+1)}>Next</button></div>
  </section>
  <section className="aic-card">
   <h3>Central Workforce connection</h3>
   {error&&<div className="aic-alert" role="alert">{error}</div>}{notice&&<div className="aic-notice" role="status">{notice}</div>}
   {!tenant?<p>Select an institution to connect.</p>:!status||String(status.tenant_id)!==tenant?<p role="status">Loading connection…</p>:<>
    <h4>{status.name}</h4>
    <p>Institution reference: <code>{status.external_ref}</code></p>
    <p>Status: <strong>{status.status}</strong> · Credential: {status.credential_source}</p>
    <p>Central enforcement: <strong>{status.enforcement_enabled?'Enabled':'Off — validation mode'}</strong></p>
    {status.workspace_id&&<p>Central workspace: <code>{status.workspace_id}</code></p>}
    {status.installation_id&&<p>Installation: <code>{status.installation_id}</code></p>}
    {!status.pairing_ready?<div className="aic-small-note">The platform administrator must complete the one-time encryption, HTTPS origin and database setup first.</div>:<form onSubmit={e=>{e.preventDefault();if(status.status==='active'&&!confirm('Replace this connection credential while retaining its existing workspace and status?'))return;action('pair',{code:code.trim()});}}>
     <p>In Workforce, select the matching business, open Integrations and generate a code for the exact institution reference above. New links are paused until you activate them; existing links keep their status. No reusable token is displayed or copied.</p>
     <label>One-time pairing code<input type="password" autoComplete="off" spellCheck={false} maxLength={47} value={code} onChange={e=>setCode(e.target.value)} required disabled={busy}/></label>
     <button type="submit" disabled={busy||!/^wfp_[A-Za-z0-9_-]{43}$/.test(code.trim())}>{status.workspace_id?'Replace credential':'Pair institution'}</button>
    </form>}
    <div className="aic-actions">
     {status.status==='paused'&&<button disabled={busy} onClick={()=>{if(confirm('Activate this connection? The central learning grant must be valid.'))action('activate',{});}}>Verify and activate</button>}
     {status.status==='active'&&<button disabled={busy} onClick={()=>{if(confirm('Pause this link? When global enforcement is enabled, new central AI requests will be denied.'))action('pause',{});}}>Pause</button>}
     <button disabled={busy} onClick={()=>setRefresh(n=>n+1)}>Refresh status</button>
    </div>
    {status.status==='active'&&status.assisted_url&&<section className="aic-small-note">
     <h4>WhatsApp messaging</h4>
     <p>Open this institution’s consent-based messaging workspace. Use assisted messaging without a Cloud API token, or manage official campaigns there. Workforce requires its own authorized sign-in; no student records or connector credentials are transferred.</p>
     <a href={status.assisted_url} target="_blank" rel="noopener noreferrer">Open AI Workforce Connect ↗</a>
    </section>}
    <p className="aic-small-note">Pairing does not enable the AI provider, purchase credits, or bypass local eduVerse learning and learner authorization controls. Manage offer allowances in Workforce.</p>
   </>}
  </section>
 </div>;
}
