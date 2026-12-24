(() => {
  const tenant = location.pathname.split('/')[2];
  const institution = document.querySelector('#institution');
  const intake = document.querySelector('#intake-status');
  const application = document.querySelector('#application-form');
  const tracking = document.querySelector('#tracking-form');
  const result = document.querySelector('#tracking-result');
  const documentForm = document.querySelector('#document-form');
  const documentResult = document.querySelector('#document-result');
  const documentError = document.querySelector('#document-error');
  const labels = { submitted: 'Submitted for review', admitted: 'Admitted', rejected: 'Not admitted' };
  const root = '/api/v1/public-admissions';
  let activeCode = '';
  let rejectedDocuments = [];
  const checklist = document.createElement('div');
  checklist.setAttribute('aria-label', 'Application document checklist');
  result.after(checklist);
  function showChecklist(payload) {
    checklist.replaceChildren();
    for (const item of payload.checklist || []) {
      const line = document.createElement('p');
      line.textContent = item.type.replaceAll('_', ' ') + ': ' + (item.accepted ? 'Accepted' : 'An accepted document is required');
      checklist.append(line);
    }
    for (const item of payload.documents || []) {
      const line = document.createElement('p');
      line.textContent = item.original_name + ': ' + item.review_status + (item.review_note ? ' | ' + item.review_note : '');
      checklist.append(line);
    }
    rejectedDocuments = (payload.documents || []).filter(item => item.review_status === 'rejected');
    const replacement = documentForm.elements.namedItem('replace_document_id');
    replacement.replaceChildren(new Option('Upload a new document', ''));
    rejectedDocuments.forEach(item => replacement.add(new Option(item.original_name, item.id)));
  }
  documentForm.elements.namedItem('replace_document_id').onchange = event => {
    const item = rejectedDocuments.find(item => String(item.id) === event.target.value);
    documentForm.elements.namedItem('replace_revision').value = item?.revision || '';
    if (item) documentForm.elements.namedItem('document_type').value = item.document_type;
  };

  async function request(path, data) {
    const response = await fetch(root + path, data ? {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...data, tenant, ...(path === '/status' ? { include_documents: true } : {}) }),
    } : {});
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new FormRequestError(payload, 'The request could not be completed.');
    return payload;
  }

  function submit(form, path, errorId, onSuccess) {
    const error = document.querySelector(errorId);
    const button = form.querySelector('[type="submit"]');
    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (button.disabled) return;
      button.disabled = true;
      error.hidden = true;
      clearFormErrors(form);
      try {
        const payload = Object.fromEntries(new FormData(form));
        if (path === '/status') {
          result.textContent = '';
          enableDocuments(null);
        }
        await onSuccess(await request(path, payload), payload);
      } catch (failure) {
        showFormErrors(form, error, failure);
      } finally {
        button.disabled = false;
      }
    });
  }

  function enableDocuments(code) {
    documentForm.reset();
    clearFormErrors(documentForm);
    documentError.hidden = true;
    documentResult.textContent = '';
    activeCode = code || '';
    documentForm.hidden = !activeCode;
  }

  documentForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = documentForm.querySelector('[type="submit"]');
    if (!activeCode || button.disabled) return;
    button.disabled = true;
    documentResult.textContent = '';
    documentError.hidden = true;
    clearFormErrors(documentForm);
    try {
      const data = new FormData(documentForm);
      data.append('tenant', tenant);
      data.append('tracking_code', activeCode);
      const response = await fetch(root + '/documents', { method: 'POST', body: data });
      const payload = await response.json().catch(() => ({}));
      if (!response.ok) throw new FormRequestError(payload, 'The document could not be uploaded.');
      documentForm.reset();
      documentResult.textContent = 'Uploaded ' + payload.original_name;
      showChecklist(await request('/status', { tracking_code: activeCode }));
    } catch (failure) {
      showFormErrors(documentForm, documentError, failure);
    } finally {
      button.disabled = false;
    }
  });

  async function load() {
    if (!tenant) {
      intake.textContent = 'Open the admissions link provided by your institution.';
      return;
    }
    try {
      const page = await request('?' + new URLSearchParams({ tenant }));
      institution.textContent = page.institution;
      tracking.hidden = false;
      if (!page.data.length) {
        intake.textContent = 'This institution is not accepting new applications right now.';
        return;
      }
      intake.textContent = 'Choose an academic year to apply, or use your private code to check an application.';
      const years = application.elements.namedItem('academic_year_id');
      years.add(new Option('Choose academic year…', ''));
      page.data.forEach(year => years.add(new Option(year.name, year.id)));
      application.hidden = false;
    } catch (failure) {
      intake.textContent = failure.message;
    }
  }

  submit(application, '/apply', '#application-error', payload => {
    application.reset();
    application.hidden = true;
    document.querySelector('#receipt-number').textContent = payload.application_number;
    document.querySelector('#receipt-code').value = payload.tracking_code;
    document.querySelector('#receipt').hidden = false;
    document.querySelector('#receipt-heading').focus();
    enableDocuments(payload.tracking_code);
  });
  submit(tracking, '/status', '#tracking-error', (payload, input) => {
    result.textContent = payload.application_number + ' · ' + (labels[payload.status] || 'Contact the institution');
    enableDocuments(payload.status === 'submitted' ? input.tracking_code : null);
    showChecklist(payload);
  });
  load();
})();
