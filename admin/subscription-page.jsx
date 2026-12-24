import React, { useState } from 'react';

export default function SubscriptionPage({ identity, catalogue, onChange }) {
  const [targetId, setTargetId] = useState('');
  const [target, setTarget] = useState(null);
  const [plan, setPlan] = useState('basic');
  const [addons, setAddons] = useState([]);
  const [expiry, setExpiry] = useState('');
  const [reason, setReason] = useState('');
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState('');
  const api = window.portalLegacy.api;
  async function load(event) {
    event.preventDefault(); setPending(true); setMessage(''); setTarget(null);
    try {
      const data = await api('/platform/workspaces/' + targetId + '/subscription');
      setTarget(data); setPlan(['basic', 'growth', 'enterprise'].includes(data.subscription.plan) ? data.subscription.plan : '');
      setAddons(data.subscription.addons); setExpiry(data.subscription.expires_at?.replace(' ', 'T').slice(0, 16) || ''); setReason('');
    } catch (error) { setMessage(error.message); } finally { setPending(false); }
  }
  async function save(event) {
    event.preventDefault(); setPending(true); setMessage('');
    try {
      const data = await api('/platform/workspaces/' + target.workspace.id + '/subscription', { method: 'PUT', body: JSON.stringify({
        plan, addons, expires_at: expiry ? expiry.replace('T', ' ') + ':00' : null, reason, revision: target.subscription.revision,
      }) });
      setTarget({ ...target, ...data }); setReason(''); setMessage('Subscription saved and audited.');
      if (Number(target.workspace.id) === Number(identity.tenant_id)) onChange(await api('/workspace/modules'));
    } catch (error) { setMessage(error.message); } finally { setPending(false); }
  }
  return <div className="admin-subscriptions">
    <section className="panel"><h2>Your workspace plan</h2><p><strong>{({ basic: 'Basic', growth: 'Growth', enterprise: 'Enterprise', trial: 'Full access trial', legacy_all: 'Existing full access' })[catalogue.effective_plan]}</strong>{catalogue.expired ? ' · Paid access expired' : ''}</p>
      <p>Basic modules remain available when paid access expires. Subscription access and user permissions are checked separately.</p>
      {catalogue.subscription.expires_at && <p>Current entitlement expiry: {catalogue.subscription.expires_at} UTC</p>}
      <div className="admin-module-grid">{catalogue.modules.map(module => <article key={module.key} className="admin-module-card"><h3>{module.label}</h3><p>{module.basic ? 'Always included' : module.enabled ? 'Enabled add-on' : 'Not enabled'}</p></article>)}</div>
    </section>
    {identity.platform_operator ? <section className="panel"><h2>Deployment administrator controls</h2><p>Growth includes Admissions, Finance, Assessments, and Report cards. Enterprise includes every add-on. Additional modules can be assigned individually. This records access; billing and payment collection are separate. Use the workspace ID shown in Platform workspaces.</p>
      <form onSubmit={load} className="admin-plan-form"><label>Workspace ID<input type="number" min="1" required value={targetId} onChange={event => setTargetId(event.target.value)} /></label><button disabled={pending}>Load workspace subscription</button></form>
      {target && <form onSubmit={save} className="admin-plan-form"><h3>{target.workspace.name} · {target.workspace.slug}</h3>
        <label>Plan<select aria-label="Plan" required value={plan} onChange={event => setPlan(event.target.value)}><option value="">Choose a plan</option><option value="basic">Basic</option><option value="growth">Growth</option><option value="enterprise">Enterprise</option></select></label>
        <fieldset><legend>Additional modules</legend>{target.modules.filter(module => !module.basic).map(module => <label className="admin-addon-choice" key={module.key}><input type="checkbox" checked={addons.includes(module.key)} onChange={event => setAddons(event.target.checked ? [...addons, module.key] : addons.filter(key => key !== module.key))} />{module.label}</label>)}</fieldset>
        <label>Expiry (UTC, optional)<input type="datetime-local" value={expiry} onChange={event => setExpiry(event.target.value)} /></label>
        <label>Reason for change<textarea required maxLength="500" value={reason} onChange={event => setReason(event.target.value)} /></label>
        <p>Saving replaces this workspace’s plan and additional modules. Existing records are retained.</p><button disabled={pending}>Save workspace subscription</button>
      </form>}<p role="status">{message}</p>
    </section> : <section className="panel"><h2>Changing your plan</h2><p>Contact your deployment administrator to enable paid modules. Workspace owners cannot change their own subscription grants.</p></section>}
  </div>;
}
