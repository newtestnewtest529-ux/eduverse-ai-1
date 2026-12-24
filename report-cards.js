(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#report-cards');
  const student = document.querySelector('#report-student');
  const year = document.querySelector('#report-year');
  const view = document.querySelector('#report-view');
  const status = document.querySelector('#report-status');
  const sheet = document.querySelector('#report-sheet');
  const actions = document.querySelector('#report-actions');
  const previous = document.querySelector('#report-previous');
  const next = document.querySelector('#report-next');
  const print = document.querySelector('#report-print');
  const downloads = {
    pdf: document.querySelector('#report-pdf'),
    xlsx: document.querySelector('#report-xlsx'),
    csv: document.querySelector('#report-csv'),
  };
  const publish = document.querySelector('#report-publish');
  const withdraw = document.querySelector('#report-withdraw');
  const history = document.querySelector('#report-history');
  const grading = document.querySelector('#report-grading');
  const dialog = document.querySelector('#report-publication-dialog');
  const form = document.querySelector('#report-publication-form');
  const fields = document.querySelector('#report-publication-fields');
  const summary = form.querySelector('.form-error');
  const submit = form.querySelector('[type="submit"]');
  const base = '/report-cards/students';
  let page = 1;
  let request = 0;
  let manager = false;
  let saving = false;

  function element(tag, content, className) {
    const node = document.createElement(tag);
    if (content !== undefined) node.textContent = content;
    if (className) node.className = className;
    return node;
  }

  function clearReport() {
    sheet.hidden = true;
    actions.hidden = true;
    view.disabled = true;
    sheet.replaceChildren();
  }

  async function listStudents() {
    const version = ++request;
    clearReport();
    student.disabled = true;
    year.disabled = true;
    year.replaceChildren();
    status.textContent = 'Loading students…';
    try {
      const { data, meta } = await api(base + '?page=' + page);
      if (version !== request) return;
      student.replaceChildren(new Option(data.length ? 'Choose a student…' : 'No available students', ''),
        ...data.map(record => new Option(record.display_name + ' · ' + record.student_number, record.id)));
      student.disabled = !data.length;
      previous.disabled = page <= 1;
      next.disabled = page * meta.per_page >= meta.total;
      document.querySelector('#report-pagination').hidden = previous.disabled && next.disabled;
      status.textContent = data.length ? 'Select a student and academic year.' : 'No report cards are available to this account.';
      if (data.length === 1 && Number(meta.total) === 1) {
        student.value = data[0].id;
        await listYears();
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }

  async function listYears() {
    const version = ++request;
    clearReport();
    year.disabled = true;
    year.replaceChildren();
    if (!student.value) { status.textContent = 'Select a student and academic year.'; return; }
    status.textContent = 'Loading academic years…';
    try {
      const { data } = await api(base + '/' + student.value + '/years');
      if (version !== request) return;
      year.replaceChildren(new Option(data.length ? 'Choose an academic year…' : 'No academic years available', ''),
        ...data.map(record => new Option(record.name, record.id)));
      year.disabled = !data.length;
      status.textContent = data.length ? 'Choose an academic year.' : 'This student has no academic-year enrollments.';
      if (data.length) {
        year.value = data[0].id;
        view.value = 'live';
        await preview(true);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }

  function render(data) {
    const identity = element('div', undefined, 'report-identity');
    identity.append(element('p', data.institution), element('h3', data.student.display_name),
      element('p', data.student.student_number + ' · ' + data.year.name),
      element('p', data.year.starts_on + ' to ' + data.year.ends_on));
    if (data.view === 'published') {
      identity.append(element('p', 'Published report · Version ' + data.publication.version_number, 'report-publication-status'));
      identity.append(element('p', data.publication.reference + ' · ' + data.publication.published_at + ' UTC'));
    } else {
      identity.append(element('p', 'Live preview', 'report-publication-status'));
    }
    sheet.append(identity);
    if (data.attendance) {
      const section = element('section');
      const grid = element('dl', undefined, 'report-metrics');
      for (const [label, key] of [['Sessions marked', 'total'], ['Present', 'present'], ['Late', 'late'], ['Absent', 'absent'], ['Excused', 'excused']]) {
        const cell = element('div');
        cell.append(element('dt', label), element('dd', data.attendance[key]));
        grid.append(cell);
      }
      section.append(element('h4', 'Attendance summary'), grid);
      sheet.append(section);
    }
    if (data.exams) {
      const section = element('section');
      section.append(element('h4', 'School exam results'));
      for (const exam of data.exams) {
        const row = element('div', undefined, 'report-exam');
        const label = element('span', exam.title);
        label.append(element('small', [exam.subject, exam.class_name, exam.section_name].join(' · ')));
        const result = element('span', undefined, 'report-exam-result');
        result.append(element('strong', exam.best_score + ' / ' + exam.possible_points));
        if (exam.grade !== null && exam.grade !== undefined) result.append(element('small', 'Grade ' + exam.grade));
        row.append(label, result);
        section.append(row);
      }
      if (!data.exams.length) section.append(element('p', 'No finalized school exam results for this year.'));
      else section.append(element('p', 'Each result shows the best finalized attempt.', 'report-note'));
      sheet.append(section);
    }
    if (data.comments) {
      const comments = element('section');
      comments.append(element('h4', 'Academic comments'), element('p', data.comments, 'report-comments'));
      sheet.append(comments);
    }
    sheet.append(element('p', data.view === 'published' ? 'This version records the results at the time of publication.'
      : 'Live report based on the current academic records.', 'report-note'));
    sheet.hidden = false;
    actions.hidden = false;
  }

  async function preview(preferPublished = false) {
    const version = ++request;
    clearReport();
    if (!student.value || !year.value) { status.textContent = 'Choose an academic year.'; return; }
    const path = base + '/' + student.value + '/years/' + year.value;
    const filename = 'report-card-' + student.value + '-' + year.value;
    status.textContent = 'Loading report card…';
    try {
      let data = await api(path + '?view=' + view.value);
      if (version !== request) return;
      if (preferPublished && !manager && data.publication && data.view !== 'published') {
        data = await api(path + '?view=published');
        if (version !== request) return;
      }
      render(data);
      view.querySelector('[value="published"]').disabled = !data.publication;
      view.value = data.view;
      view.disabled = !data.publication;
      status.textContent = '';
      const publishedVersion = data.view === 'published' ? data.publication.version_number : null;
      const suffix = publishedVersion === null ? '' : '-v' + publishedVersion;
      downloads.pdf.textContent = data.pdf_signing_configured ? 'Download report card PDF (signed)' : 'Download report card PDF';
      Object.entries(downloads).forEach(([format, button]) => {
        const query = new URLSearchParams({ view: data.view, format });
        if (publishedVersion !== null) query.set('version', publishedVersion);
        button.onclick = () => downloadAssessmentReport(path + '/export?' + query, filename + suffix + '.' + format, button);
      });
      publish.hidden = !manager || Boolean(data.publication);
      withdraw.hidden = !manager || !data.publication;
      history.hidden = !manager;
      if (manager) {
        publish.onclick = () => publicationEditor(path);
        withdraw.onclick = () => publicationEditor(path, data.publication.version_number);
        history.onclick = () => publicationHistory(path);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }

  function openReportDialog(title, inputs, label, action) {
    document.querySelector('#report-publication-title').textContent = title;
    clearFormErrors(form);
    fields.replaceChildren(...inputs);
    summary.hidden = true;
    submit.disabled = false;
    submit.hidden = !action;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!action || submit.disabled) return;
      saving = true;
      submit.disabled = true;
      summary.hidden = true;
      clearFormErrors(form);
      try {
        await action(Object.fromEntries(new FormData(form)));
        dialog.close();
      } catch (failure) {
        showFormErrors(form, summary, failure);
      } finally {
        saving = false;
        submit.disabled = false;
      }
    };
    dialog.showModal();
  }

  function publicationEditor(path, version = null) {
    const revoke = version !== null;
    const field = element('label', revoke ? 'Withdrawal reason' : 'Academic comments (optional)', 'form-field');
    const input = element('textarea');
    input.name = revoke ? 'reason' : 'comments';
    input.required = revoke;
    input.maxLength = revoke ? 500 : 2000;
    field.append(input);
    openReportDialog(revoke ? 'Withdraw report card' : 'Publish report card', [
      element('p', revoke ? 'This removes version ' + version + ' from student and guardian access. The administrator history is kept.'
        : 'This publishes the current academic records. Later changes to attendance, exam results, and grading scales will appear in the live preview.'),
      field,
    ], revoke ? 'Confirm withdrawal' : 'Confirm publication', async payload => {
      if (revoke) payload.version_number = version;
      await api(path + (revoke ? '/withdraw' : '/publications'), { method: 'POST', body: JSON.stringify(payload) });
      view.value = 'live';
      await preview();
      if (!revoke && !view.querySelector('[value="published"]').disabled) {
        view.value = 'published';
        await preview();
      }
      notify(revoke ? 'Report card withdrawn' : 'Report card published');
    });
  }

  async function publicationHistory(path) {
    try {
      const { data } = await api(path + '/publications');
      const rows = data.map(record => {
        const block = element('section');
        block.append(element('strong', 'Version ' + record.version_number + ' · ' + record.reference),
          element('p', 'Published ' + record.published_at + ' UTC'));
        if (record.withdrawn_at) block.append(element('p', 'Withdrawn ' + record.withdrawn_at + ' UTC · ' + record.withdrawal_reason));
        return block;
      });
      openReportDialog('Publication history', rows.length ? rows : [element('p', 'No versions have been published.')], '', null);
    } catch (failure) {
      notify(failure.message);
    }
  }

  function gradeBand({ label = '', minimum_percent = '' } = {}) {
    const row = element('fieldset', undefined, 'report-grade-band');
    const legend = element('legend', 'Grade band');
    const labelField = element('label', 'Grade label', 'form-field');
    const labelInput = element('input');
    labelInput.value = label;
    labelInput.required = true;
    labelInput.maxLength = 20;
    labelField.append(labelInput);
    const minimumField = element('label', 'Minimum percentage', 'form-field');
    const minimum = element('input');
    minimum.type = 'number';
    minimum.inputMode = 'decimal';
    minimum.min = '0';
    minimum.max = '100';
    minimum.step = '0.01';
    minimum.value = minimum_percent;
    minimum.required = true;
    minimumField.append(minimum);
    const remove = element('button', 'Remove band', 'text-button');
    remove.type = 'button';
    row.append(legend, labelField, minimumField, remove);
    return row;
  }

  async function gradingEditor() {
    grading.disabled = true;
    try {
      const { data: years } = await api('/academic-years');
      const yearLabel = element('label', 'Grading academic year', 'form-field');
      const picker = element('select');
      picker.append(new Option('Choose an academic year…', ''), ...years.map(record => new Option(record.name, record.id)));
      picker.value = year.value || years[0]?.id || '';
      yearLabel.append(picker);
      const feedback = element('p');
      feedback.setAttribute('role', 'status');
      const list = element('fieldset', undefined, 'report-grade-bands');
      const add = element('button', 'Add grade band', 'text-button');
      add.type = 'button';
      let current;
      let revision;
      let requestNumber = 0;

      function appendBand(band) {
        const row = gradeBand(band);
        list.append(row);
        add.disabled = list.children.length >= 12;
        row.querySelector('button').onclick = () => {
          clearFormErrors(form);
          summary.hidden = true;
          const target = row.nextElementSibling || row.previousElementSibling;
          row.remove();
          add.disabled = false;
          (target?.querySelector('input') || add).focus();
        };
        return row;
      }

      async function loadBands() {
        const id = picker.value;
        const number = ++requestNumber;
        current = null;
        clearFormErrors(form);
        summary.hidden = true;
        list.replaceChildren();
        submit.disabled = true;
        add.disabled = true;
        feedback.textContent = id ? 'Loading the grading scale…' : 'Choose an academic year to edit its scale.';
        if (!id) return;
        try {
          const data = await api('/report-cards/years/' + id + '/grading-scale');
          if (number !== requestNumber || !picker.isConnected || !dialog.open) return;
          current = id;
          revision = data.revision;
          data.bands.forEach(appendBand);
          add.disabled = list.children.length >= 12;
          submit.disabled = false;
          feedback.textContent = data.bands.length ? '' : 'This year currently shows scores only.';
        } catch (failure) {
          if (number === requestNumber && picker.isConnected && dialog.open) feedback.textContent = failure.message;
        }
      }

      openReportDialog('Grading scales', [
        yearLabel,
        element('p', 'Each exam uses the band with the highest minimum percentage the score meets. Include a 0% band. Remove all bands to show scores only.'),
        feedback, list, add,
      ], 'Save grading scale', async () => {
        const bands = Array.from(list.children, row => {
          const [label, minimum] = row.querySelectorAll('input');
          return { label: label.value, minimum_percent: minimum.value };
        });
        picker.disabled = true;
        list.disabled = true;
        add.disabled = true;
        try {
          await api('/report-cards/years/' + current + '/grading-scale', {
            method: 'PUT', body: JSON.stringify({ revision, bands }),
          });
          if (String(year.value) === current) await preview();
          notify('Grading scale saved');
        } finally {
          picker.disabled = false;
          list.disabled = false;
          add.disabled = list.children.length >= 12;
        }
      });
      add.onclick = () => appendBand().querySelector('input').focus();
      picker.onchange = loadBands;
      await loadBands();
    } catch (failure) {
      notify(failure.message);
    } finally {
      grading.disabled = false;
    }
  }

  print.onclick = () => {
    document.body.classList.add('printing-report');
    try { window.print(); } finally { document.body.classList.remove('printing-report'); }
  };
  student.onchange = listYears;
  year.onchange = () => { view.value = 'live'; return preview(true); };
  view.onchange = () => preview();
  grading.onclick = gradingEditor;
  form.querySelector('.close').onclick = () => { if (!saving) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
  previous.onclick = () => { page--; listStudents(); };
  next.onclick = () => { page++; listStudents(); };
  api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin', 'student', 'guardian', 'parent'].includes(role)) return;
    manager = ['organization_owner', 'platform_admin'].includes(role);
    grading.hidden = !manager;
    panel.hidden = false;
    document.querySelector('a[href="#report-cards"]').hidden = false;
    return listStudents();
  }).catch(failure => { status.textContent = failure.message; });
})();
