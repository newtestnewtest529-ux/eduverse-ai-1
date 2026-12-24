(() => {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'text-button';
  button.textContent = 'Signed-in devices';
  document.querySelector('#signOut').before(button);
  const dialog = document.createElement('dialog');
  dialog.className = 'panel';
  dialog.setAttribute('aria-label', 'Signed-in devices');
  const title = document.createElement('h2');
  title.textContent = 'Signed-in devices';
  const status = document.createElement('p');
  status.setAttribute('role', 'status');
  const list = document.createElement('div');
  const previous = document.createElement('button');
  previous.textContent = 'Previous devices';
  const next = document.createElement('button');
  next.textContent = 'Next devices';
  const others = document.createElement('button');
  others.textContent = 'Sign out other devices';
  const close = document.createElement('button');
  close.textContent = 'Close';
  close.onclick = () => dialog.close();
  dialog.append(title, status, list, previous, next, others, close);
  document.body.append(dialog);
  let page = 1;
  let pending = false;
  async function refresh() {
    if (pending) return;
    pending = true;
    others.disabled = previous.disabled = next.disabled = true;
    list.replaceChildren();
    status.textContent = 'Loading devices…';
    try {
      const { data, meta } = await api('/auth/sessions?page=' + page);
      status.textContent = meta.total + ' active sessions. Device names are supplied when signing in.';
      for (const session of data) {
        const card = document.createElement('article');
        card.className = 'operations-card';
        const name = document.createElement('h3');
        name.textContent = session.device_name + (session.current ? ' · This device' : '');
        const seen = document.createElement('p');
        seen.textContent = 'Last active ' + session.last_seen_at + ' · Expires ' + session.expires_at;
        const revoke = document.createElement('button');
        revoke.textContent = session.current ? 'Sign out this device' : 'Sign out device';
        revoke.onclick = () => remove('/auth/sessions/' + session.id, session.current);
        card.append(name, seen, revoke);
        list.append(card);
      }
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
    } catch (failure) { status.textContent = failure.message; }
    finally { pending = false; others.disabled = previous.disabled = next.disabled = false; }
  }
  function signedOut() {
    localStorage.removeItem('eduverse_token');
    localStorage.removeItem('eduverse_tenant');
    location.replace('/sign-in');
  }
  async function remove(path, current = false) {
    if (pending) return;
    pending = true;
    try {
      await api(path, { method: 'DELETE' });
      if (current) { signedOut(); return; }
      page = 1;
    } catch (failure) { status.textContent = failure.message; return; }
    finally { pending = false; }
    await refresh();
  }
  button.onclick = () => { dialog.showModal(); page = 1; refresh(); };
  previous.onclick = () => { page--; refresh(); };
  next.onclick = () => { page++; refresh(); };
  others.onclick = () => remove('/auth/sessions/others');
  document.querySelector('#signOut').onclick = async event => {
    event.currentTarget.disabled = true;
    try { await api('/auth/logout', { method: 'POST' }); signedOut(); }
    catch (failure) { notify(failure.message); document.querySelector('#signOut').disabled = false; }
  };
})();

const operationsEditor = (() => {
  const dialog = document.querySelector('#operations-dialog');
  const form = document.querySelector('#operations-form');
  const submit = form.querySelector('[type="submit"]');
  const error = form.querySelector('.form-error');
  const element = (tag, label) => {
    const node = document.createElement(tag);
    node.textContent = label;
    return node;
  };
  function field(name, label, type = 'text', options = {}) {
    const wrapper = element('label', label);
    wrapper.className = 'form-field';
    const control = document.createElement(['select', 'textarea'].includes(type) ? type : 'input');
    if (control.tagName === 'INPUT') control.type = type;
    control.name = name;
    control.setAttribute('aria-label', label);
    control.required = !options.optional;
    if (options.max) control.maxLength = options.max;
    if (type === 'number') { control.min = '1'; control.max = '65535'; }
    if (options.choices) control.replaceChildren(new Option('Choose…', ''),
      ...options.choices.map(([value, title]) => new Option(title, value)));
    if (options.value !== undefined) control.value = options.value;
    wrapper.append(control);
    return wrapper;
  }
  function open(title, fields, label, operation, after) {
    document.querySelector('#operations-title').textContent = title;
    document.querySelector('#operations-fields').replaceChildren(...fields);
    error.hidden = true;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      error.hidden = true;
      clearFormErrors(form);
      try {
        await operation(Object.fromEntries(new FormData(form)));
        dialog.close();
        await after();
      } catch (failure) {
        if (dialog.open) showFormErrors(form, error, failure);
        else notify(failure.message);
      } finally {
        submit.disabled = false;
      }
    };
    dialog.showModal();
  }
  form.querySelector('.close').onclick = () => { if (!submit.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
  return { open, field, element };
})();

(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#school-holidays');
  const year = document.querySelector('#school-holiday-year');
  const add = document.querySelector('#school-holiday-add');
  const list = document.querySelector('#school-holiday-list');
  const status = document.querySelector('#school-holiday-status');
  const previous = document.querySelector('#school-holiday-prev');
  const next = document.querySelector('#school-holiday-next');
  let page = 1;
  let request = 0;
  const root = () => '/academic-years/' + year.value + '/holidays';

  function edit(holiday) {
    const path = root() + (holiday ? '/' + holiday.id : '');
    open(holiday ? 'Edit holiday' : 'Add holiday', [
      field('name', 'Holiday name', 'text', { max: 140, value: holiday?.name }),
      field('starts_on', 'First date', 'date', { value: holiday?.starts_on }),
      field('ends_on', 'Last date', 'date', { value: holiday?.ends_on }),
    ], 'Save holiday', data => api(path, { method: holiday ? 'PUT' : 'POST', body: JSON.stringify(data) }), async () => {
      notify('Holiday saved.');
      await render();
    });
  }

  function remove(holiday) {
    const path = root() + '/' + holiday.id;
    open('Remove holiday', [element('p', holiday.name), element('p', 'These dates will be available for scheduling.')],
      'Remove holiday', () => api(path, { method: 'DELETE' }), async () => {
        notify('Holiday removed.');
        await render();
      });
  }

  function card(holiday) {
    const item = element('article', '');
    item.className = 'operations-card';
    const controls = element('div', '');
    controls.className = 'learning-actions';
    for (const [label, action] of [['Edit holiday', edit], ['Remove holiday', remove]]) {
      const button = element('button', label);
      button.className = 'text-button';
      button.type = 'button';
      button.onclick = () => action(holiday);
      controls.append(button);
    }
    item.append(element('h3', holiday.name), element('p', holiday.starts_on === holiday.ends_on
      ? holiday.starts_on : holiday.starts_on + ' – ' + holiday.ends_on), controls);
    return item;
  }

  async function render() {
    const current = ++request;
    previous.hidden = next.hidden = true;
    add.disabled = !year.value;
    list.replaceChildren();
    if (!year.value) { status.textContent = 'Create an academic period to add holidays.'; return; }
    status.textContent = 'Loading holidays…';
    try {
      const { data, meta } = await api(root() + '?page=' + page);
      if (current !== request) return;
      if (!data.length && page > 1) { page--; return render(); }
      list.replaceChildren(...data.map(card));
      status.textContent = data.length ? '' : 'No holidays in this academic period.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
    } catch (failure) {
      if (current === request) status.textContent = failure.message;
    }
  }

  async function loadYears() {
    const selected = year.value;
    const { data } = await api('/academic-years');
    year.replaceChildren(...data.map(record => new Option(record.name, record.id)));
    if (data.some(record => String(record.id) === selected)) year.value = selected;
    page = 1;
    await render();
  }

  add.onclick = () => edit();
  year.onchange = () => { page = 1; render(); };
  previous.onclick = () => { page--; render(); };
  next.onclick = () => { page++; render(); };
  api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#school-holidays"]').hidden = false;
    document.addEventListener('academic-years:refresh', () => loadYears().catch(failure => { status.textContent = failure.message; }));
    return loadYears();
  }).catch(failure => { status.textContent = failure.message; });
})();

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

(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const compose = document.querySelector('#message-new');
  const list = document.querySelector('#message-list');
  const status = document.querySelector('#message-status');
  const previous = document.querySelector('#message-prev');
  const next = document.querySelector('#message-next');
  let page = 1;
  function write(reply) {
    const target = reply ? element('p', 'To ' + reply.contact) : field('recipient_email', 'Recipient workspace email', 'email', { max: 254 });
    open(reply ? 'Reply to message' : 'New message', [target, field('body', 'Message', 'textarea', { max: 5000 })],
      'Send message', data => api('/messages', { method: 'POST', body: JSON.stringify(reply ? { ...data, reply_to: reply.id } : data) }),
      async () => { page = 1; await render(); });
  }
  function action(label, operation) {
    const button = element('button', label);
    button.className = 'text-button';
    button.type = 'button';
    button.onclick = operation;
    return button;
  }
  async function render() {
    status.textContent = 'Loading messages…';
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/messages?page=' + page);
      list.replaceChildren();
      status.textContent = data.length ? '' : 'No direct messages.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const row of data) {
        const incoming = row.direction === 'received';
        const item = element('article', '');
        item.className = 'operations-card';
        const body = element('p', row.body);
        body.className = 'message-body';
        const date = new Date(row.sent_at.replace(' ', 'T') + 'Z').toLocaleString();
        const state = element('small', incoming ? (row.read_at ? 'Read · ' : 'Unread · ') + date : date);
        item.append(element('h3', (incoming ? 'From ' : 'To ') + row.contact), body, state);
        const actions = element('div', '');
        actions.className = 'learning-actions';
        if (row.can_reply) actions.append(action('Reply', () => write(row)));
        if (incoming && !row.read_at) actions.append(action('Mark message as read', async event => {
          const button = event.currentTarget;
          button.disabled = true;
          try {
            await api('/messages/' + row.id + '/read', { method: 'PUT' });
            state.textContent = 'Read · ' + date;
            button.remove();
          } catch (failure) {
            notify(failure.message);
            button.disabled = false;
          }
        }));
        item.append(actions);
        list.append(item);
      }
    } catch (failure) {
      status.textContent = failure.message;
    }
  }
  compose.onclick = () => write();
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    compose.hidden = !['organization_owner', 'platform_admin'].includes(role);
    return render();
  }).catch(failure => notify(failure.message));
})();

(() => {
  if (!token || !tenant) return;
  const { element } = operationsEditor;
  const panel = document.querySelector('#notifications');
  const list = document.querySelector('#notifications-list');
  const status = document.querySelector('#notifications-status');
  const previous = document.querySelector('#notifications-prev');
  const next = document.querySelector('#notifications-next');
  let page = 1;
  async function render() {
    status.textContent = 'Loading notifications…';
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/notifications?page=' + page);
      list.replaceChildren();
      status.textContent = data.length ? '' : 'No personal notifications.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const row of data) {
        const item = element('article', '');
        item.className = 'operations-card';
        const date = new Date(row.created_at.replace(' ', 'T') + 'Z').toLocaleString();
        const state = element('small', (row.read_at ? 'Read · ' : 'Unread · ') + date);
        item.append(element('h3', row.title), element('p', row.body), state);
        if (!row.read_at) {
          const button = element('button', 'Mark notification as read');
          button.type = 'button';
          button.className = 'text-button';
          button.onclick = async () => {
            button.disabled = true;
            try {
              await api('/notifications/' + row.id + '/read', { method: 'PUT' });
              state.textContent = 'Read · ' + date;
              button.remove();
            } catch (failure) {
              notify(failure.message);
              button.disabled = false;
            }
          };
          item.append(button);
        }
        list.append(item);
      }
    } catch (failure) {
      status.textContent = failure.message;
    }
  }
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    if (role !== 'student') return;
    panel.hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();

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

(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#campus');
  const picker = document.querySelector('#campus-resource');
  const create = document.querySelector('#campus-add');
  const list = document.querySelector('#campus-list');
  const status = document.querySelector('#campus-status');
  const previous = document.querySelector('#campus-prev');
  const next = document.querySelector('#campus-next');
  let page = 1;
  let version = 0;
  const title = {
    vehicles: 'Add vehicle', routes: 'Add route', hostels: 'Add hostel', rooms: 'Add hostel room',
    'transport-assignments': 'Assign transport', 'hostel-assignments': 'Assign hostel room',
  };
  const save = (path, data, method = 'POST') => api('/campus/' + path, { method, body: JSON.stringify(data) });
  async function choices(resource, label) {
    const records = [];
    let pageNumber = 1;
    let total;
    do {
      const result = await api('/campus/' + resource + '?page=' + pageNumber++);
      records.push(...result.data);
      total = result.meta.total;
      if (!result.data.length) break;
    } while (records.length < total);
    return records.map(row => [row.id, label(row)]);
  }
  const dates = row => (row.valid_from || row.starts_on) + ' to ' + (row.valid_until || row.ends_on || 'open-ended');
  function describe(kind, row) {
    switch (kind) {
      case 'vehicles': return [row.name, row.vehicle_identifier + ' · ' + row.capacity + ' seats'];
      case 'routes': return [row.name, row.vehicle_name + ' · Position ' + row.position];
      case 'hostels': return [row.name, row.address];
      case 'rooms': return [row.hostel_name + ' · Room ' + row.room_number, row.capacity + ' beds'];
      case 'transport-assignments': return [row.display_name, [row.student_number, row.vehicle_name, row.route_name, row.pickup_point, dates(row)].join(' · ')];
      default: return [row.display_name, [row.student_number, row.hostel_name, 'Room ' + row.room_number, dates(row)].join(' · ')];
    }
  }
  async function render() {
    const kind = picker.value;
    const request = ++version;
    create.textContent = title[kind];
    status.textContent = 'Loading campus records…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/campus/' + kind + '?page=' + page);
      if (version !== request) return;
      if (page > 1 && !data.length) { page--; return render(); }
      status.textContent = data.length ? '' : 'No records to show.';
      next.hidden = page * meta.per_page >= meta.total;
      previous.hidden = page === 1;
      for (const row of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        const [name, description] = describe(kind, row);
        card.append(element('h3', name));
        if (description) card.append(element('p', description));
        if (kind.endsWith('-assignments')) {
          const end = element('button', 'End assignment');
          end.className = 'text-button';
          end.type = 'button';
          end.onclick = () => open('End assignment', [
            element('p', 'Choose the last day ' + row.display_name + ' will use this place.'),
            field('ends_on', 'Final occupied date', 'date'),
          ], 'Save end date', body => save(kind + '/' + row.id + '/end', body, 'PUT'), render);
          card.append(end);
        }
        list.append(card);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }
  async function editor(kind) {
    if (kind === 'vehicles') return [
      field('name', 'Vehicle name', 'text', { max: 100 }), field('vehicle_identifier', 'Vehicle identifier', 'text', { max: 40 }),
      field('capacity', 'Seats', 'number'),
    ];
    if (kind === 'hostels') return [
      field('name', 'Hostel name', 'text', { max: 100 }), field('address', 'Address (optional)', 'text', { max: 255, optional: true }),
    ];
    if (kind === 'routes') return [
      field('vehicle_id', 'Vehicle', 'select', { choices: await choices('vehicles', row => row.name + ' · ' + row.vehicle_identifier) }),
      field('name', 'Route name', 'text', { max: 100 }), field('position', 'Route position for this vehicle', 'number'),
    ];
    if (kind === 'rooms') return [
      field('hostel_id', 'Hostel', 'select', { choices: await choices('hostels', row => row.name) }),
      field('room_number', 'Room number', 'text', { max: 32 }), field('capacity', 'Beds', 'number'),
    ];
    const transport = kind === 'transport-assignments';
    const [learners, places] = await Promise.all([
      api('/students'), transport ? choices('routes', row => row.vehicle_name + ' · ' + row.name)
        : choices('rooms', row => row.hostel_name + ' · ' + row.room_number),
    ]);
    return [
      field('student_id', 'Learner', 'select', { choices: learners.data.map(row => [row.id, row.display_name + ' · ' + row.student_number]) }),
      field(transport ? 'route_id' : 'room_id', transport ? 'Route' : 'Hostel room', 'select', { choices: places }),
      ...(transport ? [field('pickup_point', 'Pickup point', 'text', { max: 180 })] : []),
      field(transport ? 'valid_from' : 'starts_on', 'Start date', 'date'),
      field(transport ? 'valid_until' : 'ends_on', 'Final occupied date (optional)', 'date', { optional: true }),
    ];
  }
  create.onclick = async () => {
    const kind = picker.value;
    create.disabled = true;
    try {
      const controls = await editor(kind);
      if (picker.value === kind) open(title[kind], controls, 'Save record', data => save(kind, data), async () => {
        page = 1;
        await render();
      });
    } catch (failure) {
      notify(failure.message);
    } finally {
      create.disabled = false;
    }
  };
  picker.onchange = () => { page = 1; return render(); };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#campus"]').hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();

(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#operations');
  const create = document.querySelector('#announcement-new');
  const manage = document.querySelector('#announcement-manage');
  const status = document.querySelector('#announcement-status');
  const list = document.querySelector('#announcement-list');
  const previous = document.querySelector('#announcement-prev');
  const next = document.querySelector('#announcement-next');
  const audiences = [['all', 'Everyone'], ['staff', 'Staff'], ['students', 'Learners'], ['guardians', 'Guardians']];
  let managerView = false;
  let page = 1;
  let version = 0;
  const save = (suffix, method, value) => api('/announcements' + suffix, { method, body: JSON.stringify(value) });
  const utc = value => value ? new Date(value).toISOString().slice(0, 19).replace('T', ' ') : '';
  const localDisplay = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleString();
  function button(label, click) {
    const control = element('button', label);
    control.className = 'text-button';
    control.type = 'button';
    control.onclick = click;
    return control;
  }
  async function render() {
    const current = ++version;
    status.textContent = 'Loading announcements…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/announcements?page=' + page + (managerView ? '&manage=1' : ''));
      if (current !== version) return;
      if (page > 1 && !data.length) { page--; return render(); }
      status.textContent = data.length ? '' : 'No announcements to show.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const record of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        const heading = element('h3', record.title);
        const message = element('p', record.body);
        message.className = 'report-comments';
        const publication = record.publish_at ? localDisplay(record.publish_at) : '';
        const state = record.status === 'withdrawn' ? 'Withdrawn' : record.status === 'draft' ? 'Draft'
          : record.expires_at && new Date(record.expires_at.replace(' ', 'T') + 'Z') <= new Date() ? 'Expired'
            : record.publish_at && new Date(record.publish_at.replace(' ', 'T') + 'Z') > new Date() ? 'Scheduled' : 'Published';
        const description = managerView ? (audiences.find(([value]) => value === record.audience)?.[1] || 'Audience')
          + ' · ' + state + (publication ? ' · ' + publication : '') : publication + (record.read_at ? ' · Read' : ' · Unread');
        card.append(heading, element('p', description), message);
        if (managerView && record.status === 'published') {
          card.append(button('Withdraw', () => open('Withdraw announcement', [
            element('p', 'This removes “' + record.title + '” from the announcement feed.'),
          ], 'Withdraw announcement', () => save('/' + record.id + '/withdraw', 'PUT', {}), render)));
        } else if (!managerView && !record.read_at) {
          card.append(button('Mark as read', async event => {
            const control = event.currentTarget;
            control.disabled = true;
            try {
              await save('/' + record.id + '/read', 'PUT', {});
              await render();
            } catch (failure) {
              notify(failure.message);
              control.disabled = false;
            }
          }));
        }
        list.append(card);
      }
    } catch (failure) {
      if (current === version) status.textContent = failure.message;
    }
  }
  create.onclick = () => open('New announcement', [
    field('title', 'Title', 'text', { max: 180 }),
    field('body', 'Message', 'textarea', { max: 5000 }),
    field('audience', 'Audience', 'select', { choices: audiences, value: 'all' }),
    field('publish_at', 'Publish time (optional, device time)', 'datetime-local', { optional: true }),
    field('expires_at', 'Expiry time (optional, device time)', 'datetime-local', { optional: true }),
  ], 'Save announcement', value => save('', 'POST', { ...value, publish_at: utc(value.publish_at), expires_at: utc(value.expires_at) }),
  async () => {
    managerView = true;
    manage.textContent = 'Back to inbox';
    page = 1;
    await render();
  });
  manage.onclick = () => {
    managerView = !managerView;
    manage.textContent = managerView ? 'Back to inbox' : 'Manage announcements';
    page = 1;
    return render();
  };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    const manager = ['organization_owner', 'platform_admin'].includes(role);
    create.hidden = manage.hidden = !manager;
    panel.hidden = false;
    document.querySelector('a[href="#operations"]').textContent = 'Announcements';
    return render();
  }).catch(failure => notify(failure.message));
})();

(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#library');
  const toggle = document.querySelector('#library-toggle');
  const book = document.querySelector('#library-book');
  const issue = document.querySelector('#library-issue');
  const inventory = document.createElement('button');
  inventory.type = 'button';
  inventory.className = 'text-button';
  inventory.textContent = 'View copy inventory';
  inventory.hidden = true;
  issue.after(inventory);
  const reservations = document.createElement('button');
  reservations.type = 'button';
  reservations.className = 'text-button';
  reservations.textContent = 'View reservations';
  reservations.hidden = true;
  inventory.after(reservations);
  const fines = document.createElement('button');
  fines.type = 'button';
  fines.className = 'text-button';
  fines.textContent = 'View library fines';
  fines.hidden = true;
  reservations.after(fines);
  const exportReport = document.createElement('button');
  exportReport.type = 'button';
  exportReport.className = 'text-button';
  exportReport.hidden = true;
  fines.after(exportReport);
  const exportFormatLabel = element('label', 'Report format');
  exportFormatLabel.className = 'form-field';
  const exportFormat = document.createElement('select');
  exportFormat.setAttribute('aria-label', 'Library report format');
  for (const [value, label] of [['csv', 'CSV'], ['pdf', 'PDF'], ['xlsx', 'Excel']]) exportFormat.add(new Option(label, value));
  exportFormatLabel.append(exportFormat);
  exportFormatLabel.hidden = true;
  exportReport.before(exportFormatLabel);
  const search = document.querySelector('#library-search');
  const status = document.querySelector('#library-status');
  const list = document.querySelector('#library-list');
  const previous = document.querySelector('#library-prev');
  const next = document.querySelector('#library-next');
  let resource = 'books';
  let page = 1;
  let manager = false;
  let canManageFines = false;
  let canReserve = false;
  let version = 0;
  const save = (suffix, data, method = 'POST') => api('/library/' + suffix, { method, body: JSON.stringify(data) });
  function action(title, callback) {
    const button = element('button', title);
    button.className = 'text-button';
    button.type = 'button';
    button.onclick = callback;
    return button;
  }
  async function render() {
    const request = ++version;
    exportReport.hidden = !['loans', 'fines'].includes(resource);
    exportFormatLabel.hidden = exportReport.hidden;
    exportReport.textContent = (resource === 'fines' ? 'Export fines ' : 'Export loan history ') + exportFormat.selectedOptions[0].text;
    status.textContent = 'Loading library…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const query = new URLSearchParams({ page });
      if (resource === 'books') query.set('search', search.elements.search.value.trim());
      const { data, meta } = await api('/library/' + resource + '?' + query);
      if (version !== request) return;
      if (page > 1 && !data.length) { page--; return render(); }
      const empty = { books: 'No books found.', copies: 'No copies in inventory.', reservations: 'No active reservations.', fines: 'No library fines.', loans: 'No loans to show.' };
      status.textContent = data.length ? '' : empty[resource];
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const record of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        card.append(element('h3', record.title));
        if (resource === 'books') {
          const details = [record.author, record.category, record.isbn ? 'ISBN ' + record.isbn : ''].filter(Boolean);
          if (details.length) card.append(element('p', details.join(' · ')));
          if (canReserve) card.append(action('Reserve book', () => open('Reserve library book', [
            element('p', record.title), ...(manager ? [field('student_number', 'Student or learner number', 'text', { max: 60 })] : []),
          ], 'Confirm reservation', data => save('reservations', { ...data, book_id: Number(record.id) }), async () => {
            resource = 'reservations';
            toggle.textContent = 'View book catalog';
            search.hidden = true;
            page = 1;
            await render();
          })));
          if (manager) card.append(action('Edit book', () => open('Edit library book', [
            field('title', 'Book title', 'text', { max: 220, value: record.title }),
            field('author', 'Author (optional)', 'text', { optional: true, max: 180, value: record.author ?? '' }),
            field('isbn', 'ISBN (optional)', 'text', { optional: true, max: 20, value: record.isbn ?? '' }),
            field('category', 'Category (optional)', 'text', { optional: true, max: 100, value: record.category ?? '' }),
          ], 'Save book changes', data => save('books/' + record.id, {
            ...data, revision: Number(record.revision),
          }, 'PUT'), render)));
          if (manager) card.append(action('Add copy', () => open('Add copy', [
            element('p', record.title), field('barcode', 'Copy barcode', 'text', { max: 80 }),
          ], 'Save copy', data => save('copies', { ...data, book_id: record.id }), render)));
        } else if (resource === 'fines') {
          card.append(element('p', (manager ? record.display_name + ' · ' : '') + record.currency + ' ' + record.amount
            + ' · Outstanding ' + record.balance + ' · ' + (record.waived_at ? 'Waived' : record.invoice_status)));
          card.append(element('p', record.overdue_days + ' chargeable days · Daily rate ' + record.daily_rate
            + ' · Grace days ' + record.grace_days + ' · Cap ' + record.cap_amount));
          if (record.waived_at) card.append(element('p', 'Waiver reason · ' + record.waiver_reason));
          card.append(action('View fine invoice', () => document.dispatchEvent(new CustomEvent('finance:open-invoice', { detail: { id: record.invoice_id } }))));
          if (canManageFines && !record.waived_at && Number(record.paid) === 0) card.append(action('Waive fine', () => open('Waive library fine', [
            element('p', record.title + ' · ' + record.currency + ' ' + record.amount), field('reason', 'Waiver reason', 'textarea', { max: 1000 }),
          ], 'Confirm waiver', data => save('fines/' + record.id + '/waive', data, 'PUT'), render)));
        } else if (resource === 'reservations') {
          card.append(element('p', 'Queue position ' + record.position + (manager ? ' · ' + record.display_name + ' · ' + record.student_number : '')));
          card.append(action('Cancel reservation', () => open('Cancel library reservation', [element('p', record.title)],
            'Confirm cancellation', () => save('reservations/' + record.id, {}, 'DELETE'), render)));
        } else if (resource === 'copies') {
          card.append(element('p', record.barcode + ' · ' + record.status));
          if (record.status === 'loaned') card.append(element('p', 'Return the active loan before editing this copy.'));
          else card.append(action('Edit copy', () => open('Edit library copy', [
            element('p', record.title), field('barcode', 'Copy barcode', 'text', { max: 80, value: record.barcode }),
            field('status', 'Copy status', 'select', { choices: [['available', 'Available'], ['lost', 'Lost'], ['withdrawn', 'Withdrawn']], value: record.status }),
          ], 'Save copy changes', data => save('copies/' + record.id, { ...data, revision: Number(record.revision) }, 'PUT'), render)));
        } else {
          const due = record.due_at.slice(0, 10);
          const state = record.returned_at ? 'Returned ' + record.returned_at.slice(0, 10)
            : due < new Date().toISOString().slice(0, 10) ? 'Overdue since ' + due : 'Due ' + due;
          card.append(element('p', [record.barcode, ...(manager ? [record.display_name] : []), state].join(' · ')));
          if (canManageFines && record.returned_at) card.append(action('Assess overdue fine', () => open('Assess overdue fine', [
            element('p', record.title + ' · Due ' + due + ' · Returned ' + record.returned_at.slice(0, 10)),
            element('p', 'Charges use overdue UTC calendar days after the grace period, limited by the cap. Saving issues a Finance invoice.'),
            field('daily_rate', 'Daily fine rate', 'text', { value: '1.00', max: 13 }),
            field('grace_days', 'Grace days', 'text', { value: '0', max: 3 }),
            field('cap_amount', 'Maximum fine', 'text', { value: '100.00', max: 13 }),
            field('currency', 'Fine currency', 'select', { choices: ['INR', 'USD', 'EUR', 'GBP'].map(value => [value, value]), value: 'INR' }),
          ], 'Issue fine invoice', data => save('loans/' + record.id + '/fine', { ...data, grace_days: Number(data.grace_days) }), async () => {
            resource = 'fines'; toggle.textContent = 'View book catalog'; search.hidden = true; page = 1; await render();
          })));
          if (manager && !record.returned_at) card.append(action('Return copy', () => open('Return library copy', [
            element('p', record.title + ' · ' + record.barcode),
          ], 'Confirm return', () => save('loans/' + record.id + '/return', {}, 'PUT'), render)));
          if (manager && !record.returned_at) card.append(action('Renew loan', () => open('Renew library loan', [
            element('p', record.title + ' · ' + record.barcode),
            element('p', 'Current due date ' + due), field('due_on', 'New due date', 'date'),
          ], 'Save renewal', data => save('loans/' + record.id + '/renew', {
            ...data, expected_due_at: record.due_at,
          }, 'PUT'), render)));
        }
        list.append(card);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }
  toggle.onclick = () => {
    resource = resource === 'books' ? 'loans' : 'books';
    toggle.textContent = resource === 'books' ? 'View loans' : 'View book catalog';
    search.hidden = resource !== 'books';
    page = 1;
    return render();
  };
  inventory.onclick = () => {
    resource = 'copies';
    toggle.textContent = 'View book catalog';
    search.hidden = true;
    page = 1;
    return render();
  };
  reservations.onclick = () => {
    resource = 'reservations';
    toggle.textContent = 'View book catalog';
    search.hidden = true;
    page = 1;
    return render();
  };
  fines.onclick = () => {
    resource = 'fines'; toggle.textContent = 'View book catalog'; search.hidden = true; page = 1; return render();
  };
  exportFormat.onchange = () => { exportReport.textContent = (resource === 'fines' ? 'Export fines ' : 'Export loan history ') + exportFormat.selectedOptions[0].text; };
  exportReport.onclick = () => downloadAssessmentReport('/library/reports/' + resource + '?format=' + exportFormat.value, 'library-' + resource + '.' + exportFormat.value, exportReport);
  document.querySelector('#fees-dialog').addEventListener('close', () => { if (resource === 'fines') render(); });
  book.onclick = () => open('Add book', [
    field('title', 'Book title', 'text', { max: 220 }),
    field('author', 'Author (optional)', 'text', { optional: true, max: 180 }),
    field('isbn', 'ISBN (optional)', 'text', { optional: true, max: 20 }),
    field('category', 'Category (optional)', 'text', { optional: true, max: 100 }),
  ], 'Save book', data => save('books', data), async () => {
    if (resource === 'loans') return toggle.onclick();
    search.reset();
    page = 1;
    await render();
  });
  issue.onclick = () => open('Issue library loan', [
    field('barcode', 'Copy barcode', 'text', { max: 80 }),
    field('student_number', 'Student or learner number', 'text', { max: 60 }),
    field('due_on', 'Due date', 'date'),
  ], 'Issue loan', data => save('loans', data), async () => {
    if (resource === 'books') return toggle.onclick();
    page = 1;
    await render();
  });
  search.onsubmit = event => { event.preventDefault(); page = 1; return render(); };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    manager = ['organization_owner', 'platform_admin', 'librarian'].includes(role);
    const financeEnabled = window.adminPortal?.modules().modules.find(module => module.key === 'finance')?.enabled !== false;
    canManageFines = ['organization_owner', 'platform_admin'].includes(role) && financeEnabled;
    canReserve = manager || role === 'student';
    reservations.hidden = !canReserve;
    fines.hidden = !canReserve || !financeEnabled;
    if (!manager && !['student', 'teacher'].includes(role)) return;
    book.hidden = issue.hidden = !manager;
    inventory.hidden = !manager;
    panel.hidden = false;
    document.querySelector('a[href="#library"]').hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
