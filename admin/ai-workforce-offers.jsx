import React,{useEffect,useState} from 'react';

const money = paise => paise===null?'Request quote':new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR'}).format(paise/100)+'/month';
const statusText = status => ({available:'Available',paused:'Paused',planned:'Planned · not active'})[status]||status;
const toUTCInput = value => value?value.replace(' ','T').slice(0,16):'';

export default function AiWorkforceOffers({api,onDirty,manageLearning}){
  const [offers,setOffers]=useState(null),[offer,setOffer]=useState(null),[offerDraft,setOfferDraft]=useState(null);
  const [query,setQuery]=useState(''),[search,setSearch]=useState(''),[page,setPage]=useState(1),[workspaces,setWorkspaces]=useState(null);
  const [workspace,setWorkspace]=useState(null),[grant,setGrant]=useState(null),[grantDraft,setGrantDraft]=useState(null);
  const [busy,setBusy]=useState(false),[error,setError]=useState(''),[notice,setNotice]=useState(''),[refresh,setRefresh]=useState(0);
  const offerDirty=!!(offerDraft&&offer&&(offerDraft.enabled!==offer.enabled||offerDraft.price!==(offer.monthly_price_paise===null?'':String(offer.monthly_price_paise/100))));
  const grantDirty=!!(grantDraft&&grant&&(grantDraft.enabled!==grant.enabled||grantDraft.expiry!==toUTCInput(grant.expires_at)||grantDraft.reason!==''));
  useEffect(()=>{onDirty(offerDirty||grantDirty);return()=>onDirty(false);},[offerDirty,grantDirty,onDirty]);
  useEffect(()=>{let active=true;api('/platform/ai/offers').then(d=>{if(active)setOffers(d.data);}).catch(e=>{if(active)setError(e.message);});return()=>{active=false;};},[refresh]);
  useEffect(()=>{let active=true;setWorkspaces(null);api('/platform/ai/workspaces?page='+page+'&search='+encodeURIComponent(search)).then(d=>{if(active)setWorkspaces(d);}).catch(e=>{if(active)setError(e.message);});return()=>{active=false;};},[page,search,refresh]);
  useEffect(()=>{if(!workspace)return;let active=true;setGrant(null);setGrantDraft(null);api('/platform/ai/workspaces/'+workspace.id+'/offers/admissions-assistant').then(d=>{if(active)loadGrant(d);}).catch(e=>{if(active)setError(e.message);});return()=>{active=false;};},[workspace?.id,refresh]);
  function loadGrant(d){setGrant(d);setGrantDraft({enabled:d.enabled,expiry:toUTCInput(d.expires_at),reason:''});}
  function loadOffer(item){setOffer(item);setOfferDraft({enabled:item.enabled,price:item.monthly_price_paise===null?'':String(item.monthly_price_paise/100)});}
  function chooseOffer(item){if(offerDirty&&!confirm('Discard unsaved offer changes?'))return;loadOffer(item);}
  function chooseWorkspace(row){if(grantDirty&&!confirm('Discard unsaved workspace access changes?'))return;setGrant(null);setGrantDraft(null);setWorkspace(row);if(row.id===workspace?.id)setRefresh(n=>n+1);}
  async function action(run,success){setBusy(true);setError('');setNotice('');try{await run();setNotice(success);}catch(e){setError(e.message);}finally{setBusy(false);}}
  async function saveOffer(event){event.preventDefault();const price=offerDraft.price.trim();if(price&&!/^\d{1,7}(\.\d{1,2})?$/.test(price)){setError('Enter a valid INR monthly price with at most two decimals, or leave blank for a quote.');return;}
    if(offer.implemented&&offer.enabled!==offerDraft.enabled&&!confirm(offerDraft.enabled?'Resume this offer for previously granted workspaces?':'Pause this offer across all workspaces? Existing grants are retained.'))return;
    await action(async()=>{const d=await api('/platform/ai/offers/'+encodeURIComponent(offer.key),'PUT',{enabled:offerDraft.enabled,monthly_price_paise:price===''?null:Math.round(Number(price)*100),revision:offer.revision});loadOffer(d);setOffers(items=>items.map(item=>item.key===d.key?d:item));if(workspace&&!grantDirty)setRefresh(n=>n+1);},'Offer settings saved. Prices are informational; no payments were taken.');
  }
  async function saveGrant(event){event.preventDefault();await action(async()=>{const d=await api('/platform/ai/workspaces/'+workspace.id+'/offers/admissions-assistant','PUT',{enabled:grantDraft.enabled,expires_at:grantDraft.enabled&&grantDraft.expiry?grantDraft.expiry+':00Z':null,reason:grantDraft.reason,revision:grant.revision});loadGrant(d);},'Workspace admissions access saved.');
  }
  return <div className="aic-workforce">
    {(error||notice)&&<div className={error?'aic-alert':'aic-notice'} role={error?'alert':'status'}>{error||notice}</div>}
    <section className="aic-card">
      <h3>AI Workforce offers</h3><p>Manage the catalogue, pause implemented capabilities across institutions, and set indicative INR monthly prices. Planned capabilities cannot be activated. Pricing does not collect payments or create subscriptions.</p>
      {!offers?<p role="status">Loading offers…</p>:<div className="aic-offer-directory">{offers.map(item=><button className={'aic-offer-row '+(offer?.key===item.key?'selected':'')} key={item.key} onClick={()=>chooseOffer(item)} type="button" disabled={busy} aria-pressed={offer?.key===item.key}><span><strong>{item.title}</strong><small>{item.description}</small></span><span className="aic-offer-state">{statusText(item.status)}<small>{money(item.monthly_price_paise)}</small></span></button>)}</div>}
      {offer&&<form className="aic-form" onSubmit={saveOffer}><fieldset disabled={busy}><legend>Edit {offer.title}</legend>
        <label className="aic-checkbox"><input type="checkbox" checked={offerDraft.enabled} disabled={!offer.implemented} onChange={e=>setOfferDraft({...offerDraft,enabled:e.target.checked})}/>Offer enabled across workspaces</label>
        <label>Monthly price in INR (optional)<input type="text" inputMode="decimal" placeholder="Request quote" value={offerDraft.price} maxLength={10} onChange={e=>setOfferDraft({...offerDraft,price:e.target.value})}/></label>
        <p className="aic-hint">Pausing an implemented offer prevents new access; grant and content settings are retained. Previously loaded pages or client copies cannot be recalled.</p>
        <button className="aic-primary" disabled={!offerDirty}>Save offer</button>
      </fieldset></form>}
      <button type="button" disabled={busy||offerDirty||grantDirty} onClick={()=>{if(offer)setOffer(null);setOfferDraft(null);setRefresh(n=>n+1);}}>Refresh catalogue and workspace access</button>
    </section>
    <div className="aic-grid">
      <section className="aic-card"><h3>Workspace offer access</h3><p>Learning companion access and quotas remain in Workspace access. Admissions is granted separately and does not use AI model allowances.</p>
        <button type="button" disabled={busy} onClick={manageLearning}>Manage learning companion grants</button>
        <form className="aic-search" onSubmit={e=>{e.preventDefault();setPage(1);setSearch(query);}}><label>Find a workspace<input type="search" value={query} maxLength={100} onChange={e=>setQuery(e.target.value)}/></label><button disabled={busy}>Search</button></form>
        <ul className="aic-workspaces">{workspaces?.data.map(row=><li key={row.id}><div><strong>{row.name}</strong><small>{row.slug} · {row.access_status}</small></div><button type="button" disabled={busy} aria-pressed={workspace?.id===row.id} onClick={()=>chooseWorkspace(row)}>Manage offers</button></li>)}</ul>
        {workspaces?.data.length===0&&<p>No workspaces match the search.</p>}
        <div className="aic-actions"><button disabled={busy||page===1} onClick={()=>setPage(p=>p-1)}>Previous</button><span>Page {page}</span><button disabled={busy||!workspaces?.has_more} onClick={()=>setPage(p=>p+1)}>Next</button></div>
      </section>
      <section className="aic-card"><h3>{workspace?'Admissions assistant · '+workspace.name:'Select a workspace'}</h3>
        {grant&&grantDraft?<><p><strong>{grant.allowed?'Access granted':grant.expired?'Grant expired':!grant.offer_enabled?'Offer paused globally':!grant.eligible?'Workspace inactive or admissions module unavailable':'Access not granted'}</strong></p>
        {grant.reason&&<p>Last decision: {grant.reason}</p>}
        <form className="aic-form" onSubmit={saveGrant}><fieldset disabled={busy}><legend>Admissions entitlement</legend>
          <label className="aic-checkbox"><input type="checkbox" checked={grantDraft.enabled} onChange={e=>setGrantDraft({...grantDraft,enabled:e.target.checked})}/>Grant admissions assistant</label>
          <label>Expiry in UTC (optional)<input type="datetime-local" disabled={!grantDraft.enabled} value={grantDraft.expiry} onChange={e=>setGrantDraft({...grantDraft,expiry:e.target.value})}/></label>
          <label>Reason for change<textarea required maxLength={500} value={grantDraft.reason} onChange={e=>setGrantDraft({...grantDraft,reason:e.target.value})}/></label>
          <button className="aic-primary" disabled={!grantDirty||!grantDraft.reason.trim()}>Save workspace grant</button>
        </fieldset></form><p>Only an active admissions module, an active grant, an enabled global offer and the institute's approved publication can make FAQs public.</p></>:workspace?<p role="status">Loading workspace entitlement…</p>:<p>Choose an institution to grant or revoke access.</p>}
      </section>
    </div>
  </div>;
}
