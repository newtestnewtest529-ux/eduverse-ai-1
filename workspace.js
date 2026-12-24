function workspaceTerms(type) {
  return ['coaching_institute', 'training_center'].includes(type)
    ? { period: 'Training cycle', program: 'Program', group: 'Batch', person: 'Learner', level: 'Program level' }
    : { period: 'Academic year', program: 'Class', group: 'Section', person: 'Student', level: 'Grade level' };
}

function showWorkspaceLogo(value) {
  const logo = document.querySelector('#workspace-logo');
  logo.hidden = true;
  logo.removeAttribute('src');
  if (!value) return;
  try {
    const source = new URL(value);
    if (!(source.protocol === 'https:' && !source.username && !source.password) && !/^data:image\/png;base64,[A-Za-z0-9+/]+={0,2}$/.test(value)) return;
    logo.onload = () => { logo.hidden = false; };
    logo.onerror = () => { logo.hidden = true; };
    logo.src = source.href;
  } catch {
    // The institution name remains visible if the configured image is unavailable.
  }
}

document.addEventListener('DOMContentLoaded', async () => {
  if (!token || !tenant) return;
  const settings = document.querySelector('#workspace-settings');
  try {
    const me = await api('/auth/me');
    showWorkspaceLogo(me.workspace_logo_url);
    if (workspaceTerms(me.tenant_type).group === 'Batch') {
      document.querySelectorAll('[data-institute-label]').forEach(element => {
        element.textContent = element.dataset.instituteLabel;
      });
      document.querySelectorAll('[data-institute-aria]').forEach(element => {
        element.setAttribute('aria-label', element.dataset.instituteAria);
      });
    }
    if (!['organization_owner', 'platform_admin'].includes(me.role)) return;
    settings.hidden = false;
    document.querySelector('a[href="#workspace-settings"]').hidden = false;
    const editor = settings.querySelector('#workspace-type-form');
    const type = editor.elements.namedItem('tenant_type');
    const save = editor.querySelector('button');
    const error = editor.querySelector('.form-error');
    type.value = me.tenant_type;
    editor.addEventListener('submit', async event => {
      event.preventDefault();
      save.disabled = true;
      clearFormErrors(editor);
      error.hidden = true;
      try {
        await api('/workspace/type', { method: 'PUT', body: JSON.stringify({ tenant_type: type.value }) });
        location.reload();
      } catch (failure) {
        showFormErrors(editor, error, failure);
      } finally {
        save.disabled = false;
      }
    });
    setupInvitations();
    await setupInstitutionProfile();
  } catch (failure) {
    notify(failure.message);
  }
});

function setupInvitations() {
  const form = document.querySelector('#workspace-invitation-form');
  const reference = document.querySelector('#invitation-reference');
  const role = form.elements.namedItem('role');
  const number = form.elements.namedItem('reference');
  const save = form.querySelector('button');
  const revoke = document.querySelector('#invitation-revoke');
  const error = form.querySelector('.form-error');
  const status = form.querySelector('[role="status"]');
  role.onchange = () => {
    number.disabled = reference.hidden = role.value === 'guardian';
    number.required = !number.disabled;
    reference.querySelector('span').textContent = role.value === 'student' ? 'Learner number' : 'Staff number';
  };
  form.onsubmit = async event => {
    event.preventDefault();
    if (save.disabled) return;
    revoke.disabled = save.disabled = true;
    clearFormErrors(form);
    status.hidden = error.hidden = true;
    try {
      await api('/workspace/invitations', { method: 'POST', body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      status.textContent = 'Invitation email sent. The link expires in 48 hours.';
      status.hidden = false;
      form.reset();
      role.onchange();
    } catch (failure) {
      showFormErrors(form, error, failure);
    } finally {
      revoke.disabled = save.disabled = false;
    }
  };
  revoke.onclick = async () => {
    const email = form.elements.namedItem('email');
    if (!email.reportValidity() || !window.confirm('Revoke the pending invitation for ' + email.value + '?')) return;
    revoke.disabled = save.disabled = true;
    clearFormErrors(form);
    status.hidden = error.hidden = true;
    try {
      await api('/workspace/invitations/revoke', { method: 'POST', body: JSON.stringify({ email: email.value }) });
      status.textContent = 'The pending invitation was revoked.';
      status.hidden = false;
    } catch (failure) {
      showFormErrors(form, error, failure);
    } finally {
      revoke.disabled = save.disabled = false;
    }
  };
  role.onchange();
}

async function setupInstitutionProfile() {
  const form = document.querySelector('#institution-profile-form');
  const error = form.querySelector('.form-error');
  const status = document.querySelector('#institution-profile-status');
  const submit = form.querySelector('[type="submit"]');
  const invitation = document.querySelector('#profile-invitation');
  const logoForm = document.querySelector('#workspace-logo-form');
  const logoInput = logoForm.elements.namedItem('logo');
  const preview = document.querySelector('#workspace-logo-preview');
  const logoStatus = document.querySelector('#workspace-logo-status');
  const removeLogo = document.querySelector('#workspace-logo-remove');
  let previewUrl, canRemove = false;
  function renderLogo(logo) {
    if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
    preview.hidden = !logo.url;
    if (logo.url) preview.src = logo.url; else preview.removeAttribute('src');
    canRemove = logo.source === 'upload'; removeLogo.disabled = !canRemove;
    logoStatus.textContent = logo.source === 'upload' ? `Saved uploaded logo · ${logo.width} × ${logo.height} pixels` : logo.source === 'url' ? 'Using the saved external logo URL.' : 'No workspace logo configured.';
    showWorkspaceLogo(logo.url);
  }
  logoInput.onchange = () => {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    const file = logoInput.files[0];
    if (!file) return;
    if (file.size > 4 * 1024 * 1024 || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { logoStatus.textContent = 'Choose a PNG, JPEG or WebP image of 4 MB or less.'; logoInput.value = ''; return; }
    previewUrl = URL.createObjectURL(file); preview.src = previewUrl; preview.hidden = false;
    logoStatus.textContent = 'Preview only. Select Upload logo to save and optimize this image.';
  };
  async function updateLogo(method) {
    const buttons = [...logoForm.querySelectorAll('button')];
    buttons.forEach(button => { button.disabled = true; }); logoInput.disabled = true;
    logoForm.setAttribute('aria-busy', 'true'); logoStatus.textContent = method === 'POST' ? 'Uploading and optimizing logo…' : 'Removing uploaded logo…';
    try {
      const body = method === 'POST' ? new FormData() : undefined;
      if (body) body.append('logo', logoInput.files[0]);
      const response = await fetch('/api/v1/workspace/logo', { method, body, headers: { Authorization: `Bearer ${token}`, 'X-Tenant-Slug': tenant } });
      const result = await response.json();
      if (response.status === 401) { location.replace('/sign-in'); return; }
      if (!response.ok) throw new FormRequestError(result, 'Logo could not be saved.');
      renderLogo(result.logo); logoInput.value = '';
      notify(method === 'POST' ? 'Workspace logo uploaded and optimized.' : 'Uploaded logo removed.');
    } catch (failure) { logoStatus.textContent = failure.fields?.logo || failure.message; }
    finally { buttons[0].disabled = false; removeLogo.disabled = !canRemove; logoInput.disabled = false; logoForm.removeAttribute('aria-busy'); }
  }
  logoForm.onsubmit = event => { event.preventDefault(); if (logoInput.files.length) updateLogo('POST'); };
  removeLogo.onclick = () => updateLogo('DELETE');
  function dismissInvitation() {
    invitation.hidden = true;
    sessionStorage.removeItem('eduverse_new_workspace');
  }
  invitation.hidden = sessionStorage.getItem('eduverse_new_workspace') !== tenant.toLowerCase();
  document.querySelector('#profile-skip').onclick = dismissInvitation;
  status.textContent = 'Loading institution profile…';
  try {
    const { profile, logo } = await api('/workspace/profile');
    renderLogo(logo);
    for (const [key, value] of Object.entries(profile)) {
      const input = form.elements.namedItem(key);
      if (input) input.value = value;
    }
    const zones = Intl.supportedValuesOf?.('timeZone') || [];
    document.querySelector('#institution-timezones').replaceChildren(...zones.map(zone => new Option(zone)));
    status.textContent = '';
    form.hidden = false;
  } catch (failure) {
    status.textContent = failure.message;
    return;
  }
  form.onsubmit = async event => {
    event.preventDefault();
    submit.disabled = true;
    clearFormErrors(form);
    error.hidden = true;
    status.textContent = '';
    try {
      const { profile, logo } = await api('/workspace/profile', { method: 'PUT', body: JSON.stringify(Object.fromEntries(new FormData(form))) });
      for (const [key, value] of Object.entries(profile)) { const control = form.elements.namedItem(key); if (control) control.value = value ?? ''; }
      renderLogo(logo);
      notify('Institution profile saved successfully.');
      document.dispatchEvent(new Event('institution-profile-saved'));
      dismissInvitation();
      status.textContent = 'Institution profile saved.';
    } catch (failure) {
      showFormErrors(form, error, failure);
    } finally {
      submit.disabled = false;
    }
  };
}
