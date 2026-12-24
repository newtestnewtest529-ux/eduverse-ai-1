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
