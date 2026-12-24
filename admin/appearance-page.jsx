import React, { useState } from 'react';
import { applyTheme } from './theme.js';

export default function AppearancePage() {
  const [saved, setSaved] = useState(window.portalTheme);
  const [draft, setDraft] = useState(saved.effective_theme);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  async function save(event) {
    event.preventDefault(); setBusy(true); setMessage('');
    try {
      const result = await window.portalLegacy.api('/workspace/theme', { method: 'PUT', body: JSON.stringify({ ...draft, revision: saved.theme.revision }) });
      applyTheme(result); setSaved(result); setDraft(result.effective_theme);
      setMessage('Workspace appearance saved. These settings apply to workspace members after they reload.');
      window.portalLegacy.notify('Workspace appearance saved.');
    } catch (error) { setMessage(error.message); }
    finally { setBusy(false); }
  }
  async function reload() {
    setBusy(true);
    try { const result = await window.portalLegacy.api('/workspace/theme'); applyTheme(result); setSaved(result); setDraft(result.effective_theme); setMessage('Saved settings reloaded.'); }
    catch (error) { setMessage(error.message); } finally { setBusy(false); }
  }
  return <section className="panel"><h2>Workspace appearance</h2><p>Choose a consistent theme for your institution. Readable text and usable controls remain available on every plan.</p>
    {!saved.can_brand && <p>Basic includes the default palette. Additional palettes require an active Growth or Enterprise plan. Expired branding returns to the default palette without deleting saved preferences.</p>}
    <form className="admin-plan-form" onSubmit={save}>
      <label>Colour palette<select aria-label="Colour palette" value={draft.palette} onChange={event => setDraft({ ...draft, palette: event.target.value })}>{['violet', 'ocean', 'forest', 'slate'].map(value => <option key={value} value={value} disabled={!saved.can_brand && value !== 'violet'}>{value}</option>)}</select></label>
      <label>Spacing<select aria-label="Spacing" value={draft.density} onChange={event => setDraft({ ...draft, density: event.target.value })}><option value="comfortable">Comfortable</option><option value="compact">Compact</option></select></label>
      <label>Text size<select aria-label="Text size" value={draft.text_size} onChange={event => setDraft({ ...draft, text_size: event.target.value })}><option value="standard">Standard</option><option value="large">Larger text</option></select></label>
      <p>Spacing changes do not reduce the minimum button size. Custom CSS, scripts, and controls that hide required actions are not accepted.</p>
      <button type="submit" disabled={busy}>Save workspace appearance</button><button type="button" disabled={busy} onClick={reload}>Reload saved appearance</button>
    </form><p role="status">{message}</p></section>;
}
