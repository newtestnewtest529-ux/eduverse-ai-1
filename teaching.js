(() => {
  if (!token || !tenant) return;
  const path = '/school/teaching-assignments';
  const panel = document.querySelector('#teaching-access');
  const status = document.querySelector('#teaching-status');
  const list = document.querySelector('#teaching-list');
  const add = document.querySelector('#teaching-add');
  const previous = document.querySelector('#teaching-prev');
  const next = document.querySelector('#teaching-next');
  const dialog = document.querySelector('#teaching-dialog');
  const form = document.querySelector('#teaching-form');
  const fields = document.querySelector('#teaching-fields');
  const summary = form.querySelector('.form-error');
  const submit = form.querySelector('[type="submit"]');
  let page = 1;
  let request = 0;

  function element(tag, label) {
    const node = document.createElement(tag);
    if (label !== undefined) node.textContent = label;
    return node;
  }

  function select(name, label, options) {
    const field = element('label', label);
    field.className = 'form-field';
    const control = element('select');
    control.name = name;
    control.required = true;
    control.setAttribute('aria-label', label);
    control.add(new Option('Choose…', ''));
    for (const [id, title] of options) control.add(new Option(title, id));
    field.append(control);
    return field;
  }

  function edit(title, inputs, label, operation) {
    document.querySelector('#teaching-dialog-title').textContent = title;
    clearFormErrors(form);
    fields.replaceChildren(...inputs);
    summary.hidden = true;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      summary.hidden = true;
      clearFormErrors(form);
      try {
        await operation(Object.fromEntries(new FormData(form)));
        dialog.close();
        notify('Teaching access updated');
        await loadAssignments();
      } catch (failure) {
        showFormErrors(form, summary, failure);
      } finally {
        submit.disabled = false;
      }
    };
    dialog.showModal();
  }

  async function addAssignment() {
    add.disabled = true;
    try {
      const [{ data: teachers }, school, { data: subjects }] = await Promise.all([
        api('/teachers'), api('/school/register'), api('/subjects'),
      ]);
      if (!teachers.length || !school.sections.length || !subjects.length) {
        notify('Create a teacher account, section, and subject first.');
        return;
      }
      edit('Assign teaching access', [
        select('staff_id', 'Teacher', teachers.map(row => [row.id, row.display_name + ' · ' + row.staff_number])),
        select('section_id', 'Section', school.sections.map(row => [row.id, row.class_name + ' · ' + row.name])),
        select('subject_id', 'Subject', subjects.map(row => [row.id, row.name + ' · ' + row.code])),
      ], 'Save assignment', data => api(path, { method: 'POST', body: JSON.stringify(data) }));
    } catch (failure) {
      notify(failure.message);
    } finally {
      add.disabled = false;
    }
  }

  function revoke(row) {
    edit('Revoke teaching access', [
      element('p', row.teacher_name + ' will lose access to ' + row.subject_name + ' in ' + row.class_name + ' · ' + row.section_name + '.'),
      element('p', 'Existing attendance records are kept.'),
    ], 'Revoke assignment', () => api(path + '/' + row.id, { method: 'DELETE' }));
  }

  async function loadAssignments() {
    const version = ++request;
    status.textContent = 'Loading assignments…';
    try {
      const { data, meta } = await api(path + '?page=' + page);
      if (version !== request) return;
      if (!data.length && page > 1) { page--; return loadAssignments(); }
      status.textContent = meta.total ? meta.total + ' teaching assignments' : 'No teaching assignments yet.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      list.replaceChildren(...data.map(row => {
        const item = element('div');
        item.className = 'admissions-row';
        const name = element('span', row.teacher_name + ' · ' + row.staff_number);
        name.append(element('small', [row.class_name, row.section_name, row.subject_name, row.academic_year].join(' · ')));
        const remove = element('button', 'Revoke');
        remove.type = 'button';
        remove.className = 'text-button';
        remove.setAttribute('aria-label', 'Revoke ' + row.teacher_name + ' for ' + row.subject_name);
        remove.onclick = () => revoke(row);
        item.append(name, remove);
        return item;
      }));
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }

  form.querySelector('.close').onclick = () => { if (!submit.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
  panel.addEventListener('toggle', () => { if (panel.open) loadAssignments(); });
  add.onclick = addAssignment;
  previous.onclick = () => { page--; loadAssignments(); };
  next.onclick = () => { page++; loadAssignments(); };
  api('/auth/me').then(({ role }) => {
    panel.hidden = !['organization_owner', 'platform_admin'].includes(role);
  }).catch(() => {});
})();
