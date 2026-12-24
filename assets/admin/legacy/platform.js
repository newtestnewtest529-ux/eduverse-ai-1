(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#platform-workspaces');
  const form = document.querySelector('#platform-search');
  const status = document.querySelector('#platform-status');
  const list = document.querySelector('#platform-list');
  const previous = document.querySelector('#platform-prev');
  const next = document.querySelector('#platform-next');
  const history = document.querySelector('#platform-history');
  const title = document.querySelector('#platform-history-title');
  const events = document.querySelector('#platform-events');
  const root = '/platform/workspaces';
  let page = 1;
  let search = '';
  let requestId = 0;
  let historyRequestId = 0;
  const label = { school: 'School', coaching_institute: 'Coaching institute', training_center: 'Training center' };
  const historyLabels = {
    active: 'Workspace reactivated', suspended: 'Workspace suspended',
    enabled: 'Calendar subscriptions enabled', disabled: 'Calendar subscriptions disabled',
  };

  function action(name, operation) {
    const button = element('button', name);
    button.className = 'text-button';
    button.type = 'button';
    button.onclick = operation;
    return button;
  }

  async function viewHistory(workspace) {
    const request = ++historyRequestId;
    history.hidden = false;
    title.textContent = 'Access history · ' + workspace.name;
    events.replaceChildren(element('p', 'Loading access history…'));
    title.focus();
    try {
      const result = await api(root + '/' + workspace.id + '/history');
      if (request !== historyRequestId) return;
      events.replaceChildren(...result.data.map(entry => {
        const item = element('article', '');
        item.className = 'operations-card';
        const time = new Date(entry.created_at.replace(' ', 'T') + 'Z').toLocaleString();
        item.append(element('h4', historyLabels[entry.status] + ' · ' + time),
          element('p', entry.reason), element('p', 'Changed by ' + (entry.actor || 'a former operator')));
        return item;
      }));
      if (!result.data.length) events.append(element('p', 'No status changes recorded.'));
    } catch (failure) {
      if (request === historyRequestId) events.replaceChildren(element('p', failure.message));
    }
  }

  function changeAccess(workspace) {
    const suspend = workspace.access_status === 'active';
    const nextStatus = suspend ? 'suspended' : 'active';
    const name = suspend ? 'Suspend workspace' : 'Reactivate workspace';
    open(name, [
      element('p', workspace.name),
      element('p', suspend ? 'This ends current sessions, revokes calendar links, and closes public admissions.' : 'People can sign in again with their existing accounts.'),
      field('reason', 'Reason', 'textarea', { max: 500 }),
    ], name, data => api(root + '/' + workspace.id + '/status', {
      method: 'PUT', body: JSON.stringify({ ...data, access_status: nextStatus }),
    }), async () => {
      notify(suspend ? 'Workspace suspended.' : 'Workspace reactivated.');
      await render();
    });
  }

  function changeCalendar(workspace) {
    const disabling = workspace.calendar_access === 'enabled';
    const name = disabling ? 'Disable calendar subscriptions' : 'Enable calendar subscriptions';
    open(name, [
      element('p', workspace.name),
      element('p', disabling ? 'This revokes all calendar links for the workspace. Sign-in, the agenda, and in-app reminders remain available.'
        : 'People can create new calendar links if the workspace is active. Revoked links stay invalid.'),
      field('reason', 'Reason', 'textarea', { max: 500 }),
    ], name, data => api(root + '/' + workspace.id + '/calendar', {
      method: 'PUT', body: JSON.stringify({ ...data, calendar_access: disabling ? 'disabled' : 'enabled' }),
    }), async () => {
      notify(disabling ? 'Calendar subscriptions disabled.' : 'Calendar subscriptions enabled.');
      await render();
    });
  }

  async function render() {
    const request = ++requestId;
    status.textContent = 'Loading workspaces…';
    previous.hidden = next.hidden = true;
    history.hidden = true;
    historyRequestId++;
    try {
      const { data, meta } = await api(root + '?' + new URLSearchParams({ search, page }));
      if (request !== requestId) return;
      status.textContent = data.length
        ? meta.total + (meta.total === 1 ? ' workspace found.' : ' workspaces found.')
        : 'No workspaces match this search.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      list.replaceChildren(...data.map(workspace => {
        const item = element('article', '');
        item.className = 'operations-card';
        const current = workspace.access_status === 'active';
        const controls = element('div', '');
        controls.className = 'learning-actions';
        controls.append(action('Access history', () => viewHistory(workspace)));
        const calendarsEnabled = workspace.calendar_access === 'enabled';
        controls.append(action(calendarsEnabled ? 'Disable calendar subscriptions' : 'Enable calendar subscriptions', () => changeCalendar(workspace)));
        if (workspace.slug !== tenant.toLowerCase()) {
          controls.append(action(current ? 'Suspend workspace' : 'Reactivate workspace', () => changeAccess(workspace)));
        }
        item.append(element('h3', workspace.name), element('p', 'Workspace ID: ' + workspace.id),
          element('p', [workspace.slug, label[workspace.tenant_type] || workspace.tenant_type, current ? 'Active' : 'Suspended'].join(' · ')),
          element('p', calendarsEnabled ? 'Calendar subscriptions enabled' : 'Calendar subscriptions disabled'), controls);
        return item;
      }));
    } catch (failure) {
      if (request === requestId) {
        list.replaceChildren();
        status.textContent = failure.message;
      }
    }
  }

  form.onsubmit = event => {
    event.preventDefault();
    search = form.elements.namedItem('search').value.trim();
    page = 1;
    return render();
  };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(me => {
    if (!me.platform_operator) return;
    document.querySelector('a[href="#platform-workspaces"]').hidden = false;
    panel.hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
