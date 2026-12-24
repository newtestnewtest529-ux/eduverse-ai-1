(() => {
  const sessionSelect = document.querySelector('#class-session');
  const status = document.querySelector('#school-status');
  const roster = document.querySelector('#school-roster');
  const actions = document.querySelector('#school-actions');
  const exportButton = document.querySelector('#attendance-export');
  const rescheduleButton = document.querySelector('#school-reschedule');
  const attendanceStates = ['present', 'absent', 'late', 'excused'];
  let rosterRequest = 0;
  let terms = workspaceTerms('school');
  let staffRole;

  document.querySelector('#closeModal').onclick = () => modal.close();
  document.querySelector('#signOut').onclick = async event => {
    event.currentTarget.disabled = true;
    try {
      await api('/auth/logout', { method: 'POST' });
      localStorage.removeItem('eduverse_token');
      localStorage.removeItem('eduverse_tenant');
      location.replace('/sign-in');
    } catch {
      document.querySelector('#signOut').disabled = false;
      notify('Could not sign out. Try again.');
    }
  };

  function row(title, detail, control) {
    const element = document.createElement('div');
    element.className = 'attendance-row';
    const name = document.createElement('span');
    name.textContent = title;
    const caption = document.createElement('small');
    caption.textContent = detail;
    name.append(caption);
    element.append(name, control);
    return element;
  }

  async function renderRoster() {
    const request = ++rosterRequest;
    const sessionId = sessionSelect.value;
    exportButton.hidden = true;
    rescheduleButton.hidden = true;
    roster.replaceChildren();
    status.textContent = sessionId ? 'Loading roster…' : 'Schedule a class session to take attendance.';
    if (!sessionId) return;
    try {
      const { data, session } = await api('/school/sessions/' + sessionId + '/roster');
      if (request !== rosterRequest) return;
      exportButton.hidden = !data.length;
      exportButton.onclick = () => exportAttendance(sessionId);
      rescheduleButton.hidden = !session.can_reschedule;
      rescheduleButton.onclick = () => reschedule(session);
      status.textContent = data.length ? 'Choose a status for each learner. Each change saves automatically; no separate Save button is needed.' : 'No students were enrolled in this section on the session date.';
      for (const student of data) {
        const select = document.createElement('select');
        select.setAttribute('aria-label', 'Attendance for ' + student.display_name);
        const unmarked = new Option('Unmarked', '');
        unmarked.disabled = true;
        select.add(unmarked);
        attendanceStates.forEach(value => select.add(new Option(value[0].toUpperCase() + value.slice(1), value)));
        let saved = student.status || '';
        select.value = saved;
        select.onchange = async () => {
          select.disabled = true;
          try {
            const result = await api('/attendance', { method: 'POST', body: JSON.stringify({
              session_id: sessionId, student_id: student.id, status: select.value, schedule_revision: session.schedule_revision,
              ...(student.attendance_revision !== undefined ? { expected_revision: Number(student.attendance_revision) } : {}),
            }) });
            if (result.revision !== undefined) student.attendance_revision = result.revision;
            saved = select.value;
            if (sessionSelect.value === sessionId) rescheduleButton.hidden = true;
            notify('Attendance saved');
            document.dispatchEvent(new Event('home:refresh'));
          } catch (failure) {
            select.value = saved;
            notify(failure.message);
            if (sessionSelect.value === sessionId) await setupStaff(staffRole).catch(() => {});
          } finally {
            select.disabled = false;
          }
        };
        roster.append(row(student.display_name, student.student_number, select));
      }
    } catch {
      if (request === rosterRequest) status.textContent = 'Could not load this roster.';
    }
  }

  function reschedule(session) {
    const { open, field, element } = operationsEditor;
    const timeField = (name, label) => {
      const input = field(name, label + ' (' + session.schedule_timezone + ')', 'datetime-local',
        { value: session[name].replace(' ', 'T') });
      input.querySelector('input').step = '1';
      return input;
    };
    open('Reschedule session', [
      element('p', sessionSelect.selectedOptions[0]?.textContent ?? ''),
      timeField('starts_at', 'Start'), timeField('ends_at', 'End'),
      field('room', 'Room (optional)', 'text', { max: 80, optional: true, value: session.room ?? '' }),
    ], 'Save session', data => {
      for (const key of ['starts_at', 'ends_at']) {
        data[key] = data[key].replace('T', ' ');
        if (data[key].length === 16) data[key] += ':00';
      }
      return api('/school/sessions/' + session.id, { method: 'PUT', body: JSON.stringify({
        ...data, schedule_revision: session.schedule_revision, schedule_timezone: session.schedule_timezone,
      }) });
    }, async () => {
      notify('Session rescheduled.');
      document.dispatchEvent(new Event('home:refresh'));
      document.dispatchEvent(new Event('agenda:refresh'));
      await setupStaff(staffRole);
    });
  }

  async function exportAttendance(sessionId) {
    exportButton.disabled = true;
    try {
      const { data } = await api('/school/sessions/' + sessionId + '/roster');
      const rows = [['Student number', 'Student name', 'Attendance']];
      data.forEach(student => rows.push([student.student_number, student.display_name, student.status || 'Unmarked']));
      const cell = value => {
        const raw = String(value);
        const safe = /^[\s\uFEFF]*[=+\-@]|^[\t\r\n]/u.test(raw) ? "'" + raw : raw;
        return '"' + safe.replaceAll('"', '""') + '"';
      };
      const csv = rows.map(values => values.map(cell).join(',')).join('\r\n');
      const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
      const link = document.createElement('a');
      link.href = url;
      link.download = 'attendance-session-' + sessionId + '.csv';
      link.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch {
      notify('Could not export attendance.');
    } finally {
      exportButton.disabled = false;
    }
  }

  const options = (rows, label) => rows.map(record => [record.id, label(record)]);
  const byName = record => record.name;
  const sectionName = record => record.class_name + ' · ' + record.name;
  const sessionTime = session => [session.starts_at.slice(0, 16), session.schedule_timezone].filter(Boolean).join(' ');

  async function setupStaff(role) {
    actions.hidden = true;
    const manager = ['organization_owner', 'platform_admin'].includes(role);
    const [school, students, years, subjects] = await Promise.all([
      api('/school/register'), api('/students'), api('/academic-years'), api('/subjects'),
    ]);
    const sections = options(school.sections, sectionName);
    const availableSubjects = options(subjects.data, byName);
    const forms = {
      classes: ['Add ' + terms.program.toLowerCase(), [
        ['academic_year_id', terms.period, options(years.data, byName)],
        ['name', terms.program + ' name', 'text'], ['grade_level', terms.level, 'text'],
      ]],
      sections: ['Add ' + terms.group.toLowerCase(), [
        ['class_id', terms.program, options(school.classes, byName)],
        ['name', terms.group + ' name', 'text'], ['capacity', 'Capacity', 'number'],
      ]],
      enrollments: ['Enroll ' + terms.person.toLowerCase(), [
        ['section_id', terms.group, sections],
        ['student_id', terms.person, options(students.data, record => record.display_name + ' · ' + record.student_number)],
        ['enrolled_on', 'Enrollment date', 'date'],
      ]],
      'enrollments/bulk': ['Bulk enroll ' + terms.person.toLowerCase() + 's', [
        ['section_id', terms.group, sections],
        ['enrolled_on', 'Enrollment date', 'date'],
      ]],
      sessions: ['Schedule session', [
        ['section_id', terms.group, sections], ['subject_id', 'Subject', availableSubjects],
        ['starts_at', 'Start (' + school.schedule_timezone + ')', 'datetime-local'],
        ['ends_at', 'End (' + school.schedule_timezone + ')', 'datetime-local'], ['room', 'Room (optional)', 'text'],
        ['repeat_weeks', 'Number of weekly sessions (including the first)', 'number'],
      ]],
    };

    const prerequisites = {
      classes: years.data.length > 0,
      sections: school.classes.length > 0,
      enrollments: school.sections.length > 0 && students.data.length > 0,
      'enrollments/bulk': school.sections.length > 0 && students.data.length > 0,
      sessions: school.sections.length > 0 && subjects.data.length > 0,
    };
    const reasons = { classes: 'Add an academic period first.', sections: 'Add a class or program first.', enrollments: 'Add a section or batch and at least one learner first.', 'enrollments/bulk': 'Add a section or batch and at least one learner first.', sessions: 'Add a section or batch and a subject first.' };
    const help = document.querySelector('#attendance-help');
    help.hidden = !manager;
    const checklist = document.querySelector('#attendance-setup-checklist');
    checklist.replaceChildren();
    if (manager) {
      const requirements = [
        [years.data.length > 0, terms.period, () => open('year')],
        [school.classes.length > 0, terms.program, () => actions.querySelector('[data-setup-kind="classes"]').click()],
        [school.sections.length > 0, terms.group, () => actions.querySelector('[data-setup-kind="sections"]').click()],
        [subjects.data.length > 0, 'Subject', () => actions.querySelector('button').click()],
        [students.data.length > 0, terms.person, () => window.adminPortal.navigate('people')],
      ];
      for (const [done, label, run] of requirements) {
        const item = document.createElement('p');
        item.textContent = (done ? 'Ready: ' : 'Needed: ') + label + ' ';
        if (!done) {
          const button = document.createElement('button'); button.type = 'button'; button.className = 'text-button';
          button.textContent = 'Set up ' + label.toLowerCase(); button.onclick = run;
          const index = requirements.findIndex(record => record[1] === label);
          button.disabled = (index === 1 && !prerequisites.classes) || (index === 2 && !prerequisites.sections);
          item.append(button);
        }
        checklist.append(item);
      }
      const note = document.createElement('p');
      note.textContent = school.sessions.length ? 'Next: select a scheduled session below to open its learner roster.' : 'Next: use Enroll learner (or Bulk enroll learners), then Schedule session when the required records are ready.';
      checklist.append(note);
    }
    actions.replaceChildren();
    if (manager) {
      const subject = document.createElement('button');
      subject.className = 'text-button';
      subject.textContent = 'Add subject';
      subject.onclick = () => {
        const defaultSubmit = form.onsubmit;
        open('subject');
        form.onsubmit = async event => {
          event.preventDefault();
          await save('/subjects', Object.fromEntries(new FormData(form)), role);
        };
        modal.addEventListener('close', () => { form.onsubmit = defaultSubmit; }, { once: true });
      };
      actions.append(subject);
    }
    const availableForms = manager ? Object.keys(forms) : school.teaching_pairs.length ? ['sessions'] : [];
    for (const kind of availableForms) {
      const [title, inputs] = forms[kind];
      const button = document.createElement('button');
      button.className = 'text-button';
      button.textContent = title;
      button.dataset.setupKind = kind;
      button.disabled = !prerequisites[kind];
      if (button.disabled) { button.title = reasons[kind]; button.setAttribute('aria-description', reasons[kind]); }
      button.onclick = () => openSetup(kind, title, inputs, role, school.teaching_pairs, students.data, school.sections, school.schedule_timezone);
      actions.append(button);
    }
    actions.hidden = false;
    const selection = sessionSelect.value;
    sessionSelect.replaceChildren(...school.sessions.map(session => new Option(
      [session.class_name, session.section_name, session.subject_name, sessionTime(session)].join(' · '), session.id
    )));
    if (school.sessions.some(session => String(session.id) === selection)) sessionSelect.value = selection;
    document.querySelector('#session-picker').hidden = school.sessions.length === 0;
    sessionSelect.onchange = renderRoster;
    await renderRoster();
    if (!manager && !school.teaching_pairs.length) status.textContent = 'Your administrator has not assigned you a section and subject yet.';
  }

  function bulkPicker(students) {
    const field = document.createElement('fieldset');
    field.className = 'bulk-picker';
    const legend = document.createElement('legend');
    legend.textContent = terms.person + 's';
    const searchLabel = document.createElement('label');
    searchLabel.className = 'form-field';
    searchLabel.textContent = 'Search ' + terms.person.toLowerCase() + 's';
    const search = document.createElement('input');
    search.type = 'search';
    searchLabel.append(search);
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    const list = document.createElement('div');
    list.className = 'bulk-choices';
    const selected = new Set();
    const matching = student => (student.display_name + ' ' + student.student_number).toLowerCase().includes(search.value.trim().toLowerCase());

    function render() {
      const matches = students.filter(matching);
      list.replaceChildren(...matches.slice(0, 50).map(student => {
        const label = document.createElement('label');
        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.value = student.id;
        checkbox.checked = selected.has(checkbox.value);
        checkbox.disabled = selected.size >= 100 && !checkbox.checked;
        checkbox.onchange = () => {
          if (checkbox.checked) selected.add(checkbox.value);
          else selected.delete(checkbox.value);
          list.querySelectorAll('input').forEach(box => { box.disabled = selected.size >= 100 && !box.checked; });
          updateStatus(matches.length);
        };
        label.append(checkbox, student.display_name + ' · ' + student.student_number);
        return label;
      }));
      updateStatus(matches.length);
    }
    function updateStatus(matches) {
      status.textContent = selected.size + ' of 100 selected. ' + (matches === 0 ? 'No results.'
        : matches > 50 ? 'Showing 50 of ' + matches + ' matches. Refine your search for more.' : matches + ' available.');
    }
    search.oninput = render;
    field.append(legend, searchLabel, status, list);
    render();
    return { field, selected };
  }

  function reuseBatchSettings(container, batches) {
    const label = document.createElement('label');
    label.className = 'form-field';
    label.textContent = 'Reuse settings from a batch (optional)';
    const select = document.createElement('select');
    select.setAttribute('aria-label', label.textContent);
    select.add(new Option('Start with new settings', ''));
    batches.forEach(batch => select.add(new Option(sectionName(batch), batch.id)));
    select.onchange = () => {
      const batch = batches.find(record => String(record.id) === select.value);
      if (!batch) return;
      form.elements.namedItem('class_id').value = batch.class_id;
      form.elements.namedItem('capacity').value = batch.capacity;
    };
    label.append(select);
    container.prepend(label);
  }

  function openSetup(kind, title, inputs, role, pairs, students, batches, scheduleTimezone) {
    const container = document.querySelector('#fields');
    const error = document.querySelector('#formError');
    const defaultSubmit = form.onsubmit;
    action = '';
    document.querySelector('#modalEyebrow').textContent = 'ACADEMICS';
    document.querySelector('#modalTitle').textContent = title;
    error.hidden = true;
    container.replaceChildren();
    for (const [name, label, type] of inputs) {
      const field = document.createElement('label');
      field.className = 'form-field';
      field.textContent = label;
      const control = document.createElement(Array.isArray(type) ? 'select' : 'input');
      control.name = name;
      control.setAttribute('aria-label', label);
      control.required = name !== 'room';
      if (Array.isArray(type)) {
        control.add(new Option(type.length ? 'Choose…' : 'No records available', ''));
        type.forEach(([value, text]) => control.add(new Option(text, value)));
      } else {
        control.type = type;
        if (type === 'number') { control.min = '1'; control.max = '65535'; control.value = '40'; }
        if (name === 'repeat_weeks') { control.max = '26'; control.value = '1'; }
        if (name === 'name') control.maxLength = kind === 'sections' ? 80 : 100;
        if (name === 'grade_level') control.maxLength = 40;
        if (name === 'room') control.maxLength = 80;
      }
      field.append(control);
      container.append(field);
    }
    if (kind === 'sections' && terms.group === 'Batch' && batches.length) reuseBatchSettings(container, batches);
    const bulk = kind === 'enrollments/bulk' ? bulkPicker(students) : null;
    if (bulk) container.append(bulk.field);
    if (kind === 'sessions' && role === 'teacher') {
      const section = form.elements.namedItem('section_id');
      const subject = form.elements.namedItem('subject_id');
      const choices = [...subject.options].slice(1);
      const restrictSubjects = () => {
        const allowed = new Set(pairs.filter(pair => String(pair.section_id) === section.value)
          .map(pair => String(pair.subject_id)));
        subject.replaceChildren(new Option('Choose…', ''), ...choices.filter(option => allowed.has(option.value)));
        subject.disabled = allowed.size === 0;
      };
      section.addEventListener('change', restrictSubjects);
      restrictSubjects();
    }
    form.onsubmit = async event => {
      event.preventDefault();
      const data = Object.fromEntries(new FormData(form));
      if (bulk) {
        if (!bulk.selected.size) {
          showFormErrors(form, error, new FormRequestError({ messages: { student_ids: 'Select at least one learner.' } }, 'Select at least one learner.'));
          return;
        }
        data.student_ids = [...bulk.selected];
      }
      for (const field of ['starts_at', 'ends_at']) {
        if (data[field]) data[field] = data[field].replace('T', ' ') + ':00';
      }
      if (kind === 'sessions') data.schedule_timezone = scheduleTimezone;
      await save('/school/' + kind, data, role);
    };
    modal.addEventListener('close', () => { form.onsubmit = defaultSubmit; }, { once: true });
    modal.showModal();
  }

  async function save(path, data, role) {
    const submit = form.querySelector('[type="submit"]');
    const error = document.querySelector('#formError');
    submit.disabled = true;
    error.hidden = true;
    clearFormErrors(form);
    try {
      const result = await api(path, { method: 'POST', body: JSON.stringify(data) });
      if (result.enrolled_count) notify(result.enrolled_count + ' enrolled');
      else notify(result.session_count ? result.session_count + ' weekly sessions created' : 'Record saved');
    } catch (failure) {
      showFormErrors(form, error, failure);
      return;
    } finally {
      submit.disabled = false;
    }
    modal.close();
    document.dispatchEvent(new Event('home:refresh'));
    if (path === '/subjects') load();
    await setupStaff(role).catch(() => { status.textContent = 'Saved. Refresh to reload attendance setup.'; });
  }

  if (!token || !tenant) return;
  const ready = api('/auth/me').then(async ({ role, display_name, tenant_type }) => {
    terms = workspaceTerms(tenant_type);
    if (role === 'student') {
      document.querySelector('#attendance-title').textContent = 'My attendance';
      const { data } = await api('/attendance');
      status.textContent = data.length ? display_name : 'No attendance has been recorded yet.';
      for (const record of data) {
        const state = document.createElement('strong');
        state.textContent = record.status;
        roster.append(row(record.subject, sessionTime(record), state));
      }
    } else if (['organization_owner', 'platform_admin', 'teacher'].includes(role)) {
      staffRole = role;
      document.addEventListener('institution-profile-saved', () => {
        setupStaff(role).catch(failure => notify(failure.message));
      });
      if (role === 'teacher') document.querySelectorAll('[data-open="student"], [data-open="year"]').forEach(button => { button.hidden = true; });
      await setupStaff(role);
      form.addEventListener('submit', () => {
        if (action === 'year' || action === 'student') {
          const creatingYear = action === 'year';
          actions.hidden = true;
          modal.addEventListener('close', () => {
            setupStaff(role).catch(() => { status.textContent = 'Refresh to reload attendance setup.'; });
            if (creatingYear) document.dispatchEvent(new Event('academic-years:refresh'));
          }, { once: true });
        }
      });
    } else {
      status.textContent = 'Attendance is unavailable for this role.';
    }
  }).catch(() => { status.textContent = 'Could not load attendance.'; });
  homeActions.attendance = async item => {
    await ready;
    if (![...sessionSelect.options].some(option => option.value === String(item.id))) {
      sessionSelect.add(new Option(item.title + ' · ' + sessionTime(item), item.id));
    }
    document.querySelector('#session-picker').hidden = false;
    sessionSelect.value = String(item.id);
    await renderRoster();
    focusHomeDestination(sessionSelect);
  };
  homeActions.setup = async item => {
    await ready;
    if (!item.steps.period) document.querySelector('[data-open="year"]').click();
    else if (!item.steps.program) actions.querySelector('[data-setup-kind="classes"]')?.click();
    else if (!item.steps.section) actions.querySelector('[data-setup-kind="sections"]')?.click();
    else if (!item.steps.learner) document.querySelector('[data-open="student"]').click();
    else focusHomeDestination(actions);
  };
})();
