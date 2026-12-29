import React,{useEffect,useRef,useState} from 'react';

const money=paise=>new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'}).format(paise/100);
const names={ai_companion:'Learning companion',admissions_assistant:'Admissions assistant'};
const statusNames={creating:'Creating link',uncertain:'Needs reconciliation',pending:'Awaiting test payment',paid:'Verified test payment',expired:'Expired',cancelled:'Cancelled'};
export default function AiWorkforceBilling({api,platform}){
 const [data,setData]=useState(null),[error,setError]=useState(''),[notice,setNotice]=useState(''),[busy,setBusy]=useState(false);
 const [page,setPage]=useState(1),[tenantInput,setTenantInput]=useState(''),[tenant,setTenant]=useState(''),[refresh,setRefresh]=useState(0);
 const requestKeys=useRef(new Map()),flight=useRef(false);
 const base=(platform?'/platform':'')+'/ai/workforce/test-billing';
 const path=base+'?page='+page+(platform&&tenant?'&tenant_id='+encodeURIComponent(tenant):'');
 useEffect(()=>{
  let active=true;setData(null);setError('');
  api(path).then(value=>{if(active)setData(value);}).catch(e=>{if(active)setError(e.message||'Could not load test billing.');});
  return()=>{active=false;};
 },[path,refresh]);
 async function action(work){
  if(flight.current)return;flight.current=true;setBusy(true);setError('');setNotice('');
  try{const result=await work();setNotice(result);setRefresh(n=>n+1);}
  catch(e){setError(e.message||'Unable to complete this test billing action. Refresh before retrying.');}
  finally{flight.current=false;setBusy(false);}
 }
 function checkout(offer){
  if(!window.confirm('Create a one-time Razorpay TEST payment link for '+money(offer.amount_paise)+'? No real payment or access change.'))return;
  const quote=offer.key+':'+offer.revision;
  if(!requestKeys.current.has(quote))requestKeys.current.set(quote,crypto.randomUUID());
  action(async()=>{
   const order=await api('/ai/workforce/test-checkout','POST',{offer_key:offer.key,offer_revision:offer.revision,request_key:requestKeys.current.get(quote)});
   requestKeys.current.delete(quote);setPage(1);
   return order.status==='uncertain'?'Test link needs reconciliation. Do not create a replacement.':'Test order saved. Use the link in the ledger below if available.';
  });
 }
 return <section className="aic-card" aria-label="AI Workforce test billing">
  <div className="aic-card-top"><div><h3>{platform?'Workspace test billing':'Test AI Workforce checkout'}</h3><p>Razorpay sandbox · no real charges, recurring subscriptions or automatic access changes.</p></div><span className="aic-pill pending">Test mode</span></div>
  {platform&&<form className="aic-form" onSubmit={e=>{e.preventDefault();setTenant(tenantInput);setPage(1);setRefresh(n=>n+1);}}><label>Filter by workspace ID<input type="text" inputMode="numeric" pattern="[1-9][0-9]{0,8}" value={tenantInput} onChange={e=>setTenantInput(e.target.value)} placeholder="All workspaces"/></label><div className="aic-actions"><button type="submit" disabled={busy}>Apply filter</button><button type="button" disabled={busy} onClick={()=>{setTenantInput('');setTenant('');setPage(1);setRefresh(n=>n+1);}}>All workspaces</button></div></form>}
  {error&&<div role="alert" className="aic-alert">{error}</div>}{notice&&<div role="status" className="aic-notice">{notice}</div>}
  <div className="aic-actions"><button type="button" disabled={busy} onClick={()=>setRefresh(n=>n+1)}>Refresh test ledger</button></div>
  {!data?<p role="status">{error?'Test ledger unavailable.':'Loading test ledger…'}</p>:<>
  {!data.checkout_ready&&<p className="aic-small-note">Test checkout is disabled. The deployment administrator must configure dedicated Razorpay test credentials and webhook settings.</p>}
  <div className="aic-plan-grid"><article className="aic-card"><p>Test orders</p><h3>{data.totals.orders}</h3></article><article className="aic-card"><p>Verified test payments</p><h3>{data.totals.paid}</h3></article><article className="aic-card"><p>Gross captured sandbox amount</p><h3>{money(data.totals.captured_paise)}</h3><small>Not earnings, settlement or net of refunds.</small></article></div>
  {!platform&&<><h4>Available priced AI offers</h4>{data.offers.length===0?<p>No eligible paid offers are currently priced for this workspace.</p>:<div className="aic-addon-grid">{data.offers.map(offer=><article key={offer.key}><h4>{offer.title}</h4><strong>{money(offer.amount_paise)}</strong><p>One-time simulation of the current monthly offer price.</p><button type="button" disabled={busy||!data.checkout_ready} onClick={()=>checkout(offer)}>Create test payment link</button></article>)}</div>}</>}
  <h4>Test orders</h4>
  {data.data.length===0?<p>No test orders found.</p>:<div className="aic-addon-grid">{data.data.map(order=><article key={order.id}>
   <div className="aic-card-top"><strong>{names[order.offer_key]||order.offer_key}</strong><span className={'aic-pill '+(order.status==='paid'?'good':'pending')}>{statusNames[order.status]||order.status}</span></div>
   {platform&&<p>{order.workspace||'Workspace'} (ID {order.tenant_id})</p>}
   <p><strong>{money(order.amount_paise)}</strong> · Order #{order.id}</p>
   <small>Reference: {order.reference_id}</small><p>{order.created_at} UTC · Price revision {order.offer_revision}</p>
   {order.payment_id&&<small>Payment: {order.payment_id}</small>}
   {!platform&&data.checkout_ready&&order.checkout_url&&/^https:\/\/rzp\.io\/[A-Za-z0-9/_-]+$/.test(order.checkout_url)&&<p><a href={order.checkout_url} target="_blank" rel="noopener noreferrer">Open hosted test checkout</a></p>}
   {platform&&order.status!=='paid'&&<button type="button" disabled={busy||!data.checkout_ready} onClick={()=>action(async()=>{const result=await api(base+'/'+order.id+'/reconcile','POST',{});return 'Reconciled order #'+result.id+': '+statusNames[result.status]+'.';})}>Reconcile from Razorpay</button>}
   {!platform&&['uncertain','creating'].includes(order.status)&&<p>Ask the platform operator to reconcile this order before trying again.</p>}
  </article>)}</div>}
  <div className="aic-actions"><button type="button" disabled={busy||page===1} onClick={()=>setPage(p=>p-1)}>Previous</button><span>Page {page}</span><button type="button" disabled={busy||!data.has_more} onClick={()=>setPage(p=>p+1)}>Next</button></div>
  </>}
 </section>;
}
