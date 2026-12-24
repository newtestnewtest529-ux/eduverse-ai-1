(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#family');
  const picker = document.querySelector('#family-picker');
  const status = document.querySelector('#family-status');
  const content = document.querySelector('#family-content');
  const add = document.querySelector('#family-add');
  const previous = document.querySelector('#family-previous');
  const next = document.querySelector('#family-next');
  const dialog = document.querySelector('#family-dialog');
  const form = document.querySelector('#family-form');
  const fields = document.querySelector('#family-fields');
  const submit = form.querySelector('[type="submit"]');
  const summary = form.querySelector('.form-error');
  const permissions = {
    can_view_attendance: 'View attendance',
    can_view_academics: 'View academics',
    can_view_fees: 'View fees',
  };
  let guardians = [];
  let students = [];
  let page = 1;
  let selection = 0;
  let listRequest = 0;

  function node(tag, text) {
    const element = document.createElement(tag);
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function button(label, action) {
    const element = node('button', label);
    element.className = 'text-button';
    element.type = 'button';
    element.onclick = action;
    return element;
  }

  function input(name, label, { value = '', type = 'text', options, required = true, maxLength, minLength } = {}) {
    const wrapper = node('label', label);
    wrapper.className = 'form-field';
    const field = node(options ? 'select' : 'input');
    field.name = name;
    field.setAttribute('aria-label', label);
    field.required = required;
    if (options) {
      field.add(new Option('Choose…', ''));
      options.forEach(([key, label]) => field.add(new Option(label, key)));
    } else {
      field.type = type;
    }
    if (maxLength) field.maxLength = maxLength;
    if (minLength) field.minLength = minLength;
    if (type === 'password') field.autocomplete = 'new-password';
    field.value = value;
    wrapper.append(field);
    return wrapper;
  }

  function checkbox(name, label, value) {
    const wrapper = node('label', label);
    wrapper.className = 'family-check';
    const field = node('input');
    field.type = 'checkbox';
    field.name = name;
    field.checked = Boolean(Number(value));
    wrapper.prepend(field);
    return wrapper;
  }

  function open(title, elements, label = '', operation = null) {
    document.querySelector('#family-dialog-title').textContent = title;
    clearFormErrors(form);
    fields.replaceChildren(...elements);
    summary.hidden = true;
    submit.hidden = !operation;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!operation || submit.disabled) return;
      submit.disabled = true;
      clearFormErrors(form);
      summary.hidden = true;
      try {
        await operation(Object.fromEntries(new FormData(form)));
        dialog.close();
        notify('Guardian access saved');
      } catch (failure) {
        showFormErrors(form, summary, failure);
      } finally {
        submit.disabled = false;
      }
    };
    if (!dialog.open) dialog.showModal();
  }

  const write = (path, method, data) => api(path, { method, body: JSON.stringify(data) });
  const linkRoot = id => '/guardians/' + id + '/students';

  function addGuardian() {
    open('Add guardian account', [
      input('display_name', 'Guardian name', { minLength: 2, maxLength: 180 }),
      input('email', 'Email address', { type: 'email', maxLength: 254 }),
      input('phone', 'Phone (optional)', { type: 'tel', required: false, maxLength: 40 }),
      input('password', 'Temporary password', { type: 'password', minLength: 12, maxLength: 72 }),
    ], 'Create account', async payload => {
      await write('/guardians', 'POST', payload);
      page = 1;
      await loadGuardians();
    });
  }

  async function editLink(guardian, current, linked = []) {
    try {
      let selector = [];
      if (!current) {
        const { data } = await api('/students');
        const unlinked = data.filter(student => !linked.some(child => String(child.student_id) === String(student.id)));
        if (!unlinked.length) { notify('No additional students are available to link.'); return; }
        selector = [input('student_id', 'Student', { options: unlinked.map(student => [
          student.id, student.display_name + ' · ' + student.student_number,
        ]) })];
      }
      open(current ? 'Edit guardian permissions' : 'Link student', [
        ...selector, input('relationship', 'Relationship', { value: current?.relationship, maxLength: 40 }),
        ...Object.entries(permissions).map(([key, label]) => checkbox(key, label, current?.[key])),
      ], 'Save access', async payload => {
        const id = current?.student_id ?? payload.student_id;
        const flags = Object.fromEntries(Object.keys(permissions).map(key => [key, form.elements.namedItem(key).checked]));
        await write(linkRoot(guardian.id) + '/' + id, 'PUT', { relationship: payload.relationship, ...flags });
        await renderGuardian();
      });
    } catch (failure) {
      notify(failure.message);
    }
  }

  function removeLink(guardian, child) {
    open('Remove student link', [node('p', guardian.display_name + ' will lose family portal access to ' + child.display_name + '.')],
      'Remove link', async () => {
        await write(linkRoot(guardian.id) + '/' + child.student_id, 'DELETE', {});
        await renderGuardian();
      });
  }

  async function renderGuardian() {
    const request = ++selection;
    const guardian = guardians.find(row => String(row.id) === picker.value);
    content.replaceChildren();
    if (!guardian) { status.textContent = guardians.length ? 'Choose a guardian to manage access.' : 'No guardian accounts yet.'; return; }
    status.textContent = 'Loading student links…';
    try {
      const { data } = await api(linkRoot(guardian.id));
      if (request !== selection) return;
      status.textContent = guardian.email + (guardian.phone ? ' · ' + guardian.phone : '');
      content.append(button('Link another student', () => editLink(guardian, null, data)));
      if (!data.length) content.append(node('p', 'No students linked.'));
      for (const child of data) {
        const row = node('article');
        row.className = 'admissions-row';
        const info = node('span', child.display_name + ' · ' + child.student_number);
        const allowed = Object.keys(permissions).filter(key => Number(child[key])).map(key => permissions[key]);
        info.append(node('small', [child.relationship, ...allowed].join(' · ')));
        const actions = node('div');
        actions.append(button('Edit access', () => editLink(guardian, child)), button('Remove link', () => removeLink(guardian, child)));
        row.append(info, actions);
        content.append(row);
      }
    } catch (failure) {
      if (request === selection) status.textContent = failure.message;
    }
  }

  async function loadGuardians() {
    const request = ++listRequest;
    const { data, meta } = await api('/guardians?page=' + page);
    if (request !== listRequest) return;
    guardians = data;
    const current = picker.value;
    picker.replaceChildren(new Option(data.length ? 'Choose a guardian…' : 'No guardians available', ''),
      ...data.map(guardian => new Option(guardian.display_name + ' · ' + guardian.email, guardian.id)));
    if (guardians.some(row => String(row.id) === current)) picker.value = current;
    previous.disabled = page === 1;
    next.disabled = page * meta.per_page >= meta.total;
    document.querySelector('#family-pagination').hidden = previous.disabled && next.disabled;
    await renderGuardian();
  }

  function block(title) {
    const section = node('section');
    section.className = 'learning-module';
    const records = node('div');
    section.append(node('h3', title), records);
    content.append(section);
    return records;
  }

  function record(label, value) {
    const row = node('div');
    row.className = 'family-record';
    row.append(node('span', label), node('strong', value));
    return row;
  }

  async function paged(container, path, renderRow, empty, offset = 1) {
    container.replaceChildren(node('p', 'Loading…'));
    try {
      const { data, meta } = await api(path + (path.includes('?') ? '&' : '?') + 'page=' + offset);
      container.replaceChildren(...(data.length ? data.map(renderRow) : [node('p', empty)]));
      if (offset > 1) container.append(button('Previous page', () => paged(container, path, renderRow, empty, offset - 1)));
      if (offset * meta.per_page < meta.total) container.append(button('Next page', () => paged(container, path, renderRow, empty, offset + 1)));
    } catch (failure) {
      container.replaceChildren(node('p', failure.message));
    }
  }

  async function renderAcademics(container, path) {
    try {
      const { courses, assignment_grades: grades, quiz_results: quizzes, exam_results: exams } = await api(path);
      container.replaceChildren();
      container.append(node('p', courses.length ? 'Courses: ' + courses.map(course => course.title).join(', ') : 'No published courses.'));
      if (grades.length) container.append(node('h4', 'Recent assignment grades'), ...grades.map(grade =>
        record(grade.course + ' · ' + grade.title, grade.score + ' / ' + grade.max_score)));
      if (quizzes.length) container.append(node('h4', 'Recent quiz scores'), ...quizzes.map(quiz =>
        record(quiz.course + ' · ' + quiz.title, quiz.score + ' / ' + quiz.possible_points)));
      if (exams.length) container.append(node('h4', 'Recent exam scores'), ...exams.map(exam =>
        record(exam.subject + ' · ' + exam.title, exam.score + ' / ' + exam.possible_points)));
    } catch (failure) {
      container.replaceChildren(node('p', failure.message));
    }
  }

  function receiptButton(id) {
    const download = button('Download receipt PDF', () =>
      downloadAssessmentReport('/fees/payments/' + id + '/receipt', 'RCT-' + String(id).padStart(10, '0') + '.pdf', download));
    download.setAttribute('aria-label', 'Download receipt PDF for payment ' + id);
    return download;
  }

  async function viewInvoice(id) {
    try {
      const { data, items, payments, reversals = [] } = await api('/fees/invoices/' + id);
      open(data.invoice_number, [
        node('p', 'Due ' + data.due_on),
        ...items.map(item => record(item.description, data.currency + ' ' + item.amount)),
        record('Outstanding', data.currency + ' ' + data.balance),
        ...payments.map(payment => {
          const row = record('Payment · ' + (payment.paid_at?.slice(0, 10) || 'Date unavailable'), payment.currency + ' ' + payment.amount);
          row.append(receiptButton(payment.id));
          return row;
        }),
        ...reversals.map(reversal => {
          const row = record('Reversed payment', reversal.currency + ' ' + reversal.amount + ' · ' + reversal.reason);
          row.append(receiptButton(reversal.payment_id));
          return row;
        }),
      ]);
    } catch (failure) {
      notify(failure.message);
    }
  }

  function renderStudent() {
    content.replaceChildren();
    const student = students.find(row => String(row.student_id) === picker.value);
    if (!student) { status.textContent = students.length ? 'Choose a student.' : 'No students are linked to your account.'; return; }
    status.textContent = 'Relationship: ' + student.relationship;
    const path = '/family/students/' + student.student_id;
    if (Number(student.can_view_attendance)) paged(block('Attendance'), path + '/attendance',
      entry => record(entry.subject + ' · ' + entry.starts_at.slice(0, 10), entry.status), 'No attendance marks yet.');
    if (Number(student.can_view_academics)) renderAcademics(block('Academics'), path + '/academics');
    if (Number(student.can_view_fees)) {
      const formatLabel = node('label', 'Learner invoice report format');
      formatLabel.className = 'form-field';
      const format = node('select');
      format.setAttribute('aria-label', 'Learner invoice report format');
      for (const [value, title] of [['csv', 'CSV'], ['pdf', 'PDF'], ['xlsx', 'Excel']]) format.add(new Option(title, value));
      formatLabel.append(format);
      content.append(formatLabel);
      const exportButton = button('Export learner invoices CSV', () =>
        downloadAssessmentReport('/fees/reports/invoices?student_id=' + student.student_id + '&format=' + format.value, 'fee-invoices.' + format.value, exportButton));
      format.onchange = () => { exportButton.textContent = 'Export learner invoices ' + ({ csv: 'CSV', pdf: 'PDF', xlsx: 'Excel' })[format.value]; };
      content.append(exportButton, button('View learner payment ledger', () =>
        document.dispatchEvent(new CustomEvent('finance:open-ledger', { detail: { studentId: student.student_id } }))));
    }
    if (Number(student.can_view_fees)) paged(block('Fee invoices'), '/fees/invoices?student_id=' + student.student_id,
      invoice => {
        const row = record(invoice.invoice_number + ' · ' + invoice.status, invoice.currency + ' ' + invoice.balance + ' outstanding');
        row.append(button('View invoice ' + invoice.invoice_number, () => viewInvoice(invoice.id)));
        return row;
      }, 'No fee invoices yet.');
    if (!Object.keys(permissions).some(key => Number(student[key]))) {
      content.append(node('p', 'This student has no shared records yet.'));
    }
  }

  form.querySelector('.close').onclick = () => { if (!submit.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
  add.onclick = addGuardian;
  previous.onclick = () => { page--; loadGuardians().catch(failure => { status.textContent = failure.message; }); };
  next.onclick = () => { page++; loadGuardians().catch(failure => { status.textContent = failure.message; }); };

  const ready = api('/auth/me').then(async ({ role }) => {
    if (['organization_owner', 'platform_admin'].includes(role)) {
      panel.hidden = false;
      document.querySelector('a[href="#family"]').hidden = false;
      add.hidden = false;
      picker.onchange = renderGuardian;
      await loadGuardians();
    } else if (['parent', 'guardian'].includes(role)) {
      document.querySelectorAll('.hero, .metrics, .split, #learning, #attendance, aside nav a:not([href="#overview"]):not([href="#agenda"]):not([href="#family"]):not([href="#report-cards"]):not([href="#operations"])')
        .forEach(element => { element.hidden = true; });
      panel.hidden = false;
      const link = document.querySelector('a[href="#family"]');
      link.hidden = false;
      document.querySelector('#family-title').textContent = 'Family portal';
      document.querySelector('#family-picker-label span').textContent = 'Student';
      picker.setAttribute('aria-label', 'Student');
      const { data } = await api('/family/students');
      students = data;
      picker.replaceChildren(...(data.length ? data.map(student => new Option(
        student.display_name + ' · ' + student.student_number, student.student_id,
      )) : [new Option('No linked students', '')]));
      picker.onchange = renderStudent;
      renderStudent();
    }
  }).catch(failure => { status.textContent = failure.message; });
  homeActions.family = async item => {
    await ready;
    if (!students.some(student => String(student.student_id) === String(item.student_id))) {
      throw new Error('This family record is no longer available. Refresh your overview.');
    }
    picker.value = String(item.student_id);
    renderStudent();
    focusHomeDestination(picker);
  };
})();
