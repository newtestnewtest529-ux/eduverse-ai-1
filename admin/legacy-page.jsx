import React, { useEffect, useRef, useState } from 'react';
import { ensure, panels, template } from './runtime.js';

export default function LegacyPage({ module }) {
  const host = useRef(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    let active = true;
    const stash = document.getElementById('portal-module-stash');
    let nodes = [];
    setLoading(true); setError('');
    template(module).then(async () => {
      if (!active) return;
      nodes = (panels[module] || []).map(id => document.getElementById(id)).filter(Boolean);
      nodes.forEach(node => host.current.append(node));
      await ensure(module);
      if (active) { setLoading(false); nodes.forEach(node => { if (!['profile-invitation'].includes(node.id)) node.hidden = false; }); }
    }).catch(error => { if (active) { setError(error.message); setLoading(false); } });
    return () => { active = false; nodes.forEach(node => stash.append(node)); };
  }, [module, retry]);
  return <><div role="status">{loading ? 'Loading module…' : ''}</div>{error && <div role="alert" className="admin-state"><p>{error}</p><button onClick={() => setRetry(retry + 1)}>Retry module</button></div>}<div ref={host} className="admin-module-host" /></>;
}
