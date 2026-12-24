(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#workspace-reporting');
  const invite = document.querySelector('#reporting-invite');
  const code = document.querySelector('#reporting-code-value');
  const list = document.querySelector('#reporting-list');
  const status = document.querySelector('#reporting-status');
  const save = (path, data, method = 'POST') => api('/workspace/reporting/' + path, { method, body: JSON.stringify(data) });
  function card(title, details) {
    const item = element('article', '');
    item.className = 'operations-card';
    item.append(element('h3', title), element('p', details));
    return item;
  }
  const counts = row => row.learners + ' learners · ' + row.batches + ' batches or sections · ' + row.published_courses + ' published courses';
  function linkCard(row, details) {
    const item = card(row.name, details);
    const button = element('button', 'Disconnect');
    button.type = 'button';
    button.className = 'text-button';
    button.onclick = () => open('Disconnect workspace', [element('p', row.name)],
      'Confirm disconnect', () => save(row.id + '/disconnect', {}, 'PUT'), render);
    item.append(button);
    return item;
  }
  async function render() {
    status.textContent = 'Loading workspace reports…';
    try {
      const { workspace, reports, sharing } = await api('/workspace/reporting');
      list.replaceChildren(card(workspace.name + ' (this workspace)', counts(workspace)),
        ...reports.map(row => linkCard(row, counts(row))),
        ...sharing.map(row => linkCard(row, 'This workspace can view your counts.')));
      status.textContent = reports.length || sharing.length ? '' : 'No connected workspaces.';
    } catch (failure) {
      status.textContent = failure.message;
    }
  }
  invite.onclick = async () => {
    invite.disabled = true;
    try {
      const result = await save('invite', {});
      code.value = result.code;
      const expiry = new Date(result.expires_at.replace(' ', 'T') + 'Z');
      document.querySelector('#reporting-expiry').textContent = 'Share with the workspace owner. Expires ' + expiry.toLocaleString() + '.';
      document.querySelector('#reporting-code').hidden = false;
      code.select();
    } catch (failure) {
      notify(failure.message);
    } finally {
      invite.disabled = false;
    }
  };
  document.querySelector('#reporting-connect').onclick = () => open('Connect workspace',
    [field('code', 'Sharing code', 'text', { max: 48 })], 'Connect workspace', data => save('connect', data), render);
  api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#workspace-reporting"]').hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
