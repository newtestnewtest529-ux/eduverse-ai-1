class FormRequestError extends Error {
  constructor(payload, fallback) {
    const messages = payload?.messages ?? {};
    const fields = Object.fromEntries(Object.entries(messages)
      .filter(([name, message]) => name !== 'error' && typeof message === 'string'));
    super(messages.error || payload?.error?.message ||
      (Object.keys(fields).length ? 'Review the highlighted fields.' : fallback));
    this.fields = fields;
  }
}

function clearFormErrors(form) {
  form.querySelectorAll('[data-api-field-error]').forEach(detail => {
    const input = form.elements.namedItem(detail.dataset.apiFieldError);
    input.removeAttribute('aria-invalid');
    const description = (input.getAttribute('aria-describedby') || '').split(/\s+/)
      .filter(id => id && id !== detail.id).join(' ');
    if (description) input.setAttribute('aria-describedby', description);
    else input.removeAttribute('aria-describedby');
    detail.remove();
  });
}

function showFormErrors(form, summary, error) {
  clearFormErrors(form);
  const unmatched = [];
  let firstInvalid;
  for (const [name, message] of Object.entries(error.fields ?? {})) {
    const input = form.elements.namedItem(name);
    if (!(input instanceof HTMLElement)) {
      unmatched.push(message);
      continue;
    }
    const detail = document.createElement('span');
    detail.className = 'field-error';
    detail.id = form.id + '-' + name + '-error';
    detail.dataset.apiFieldError = name;
    detail.textContent = message;
    input.setAttribute('aria-invalid', 'true');
    const description = input.getAttribute('aria-describedby');
    input.setAttribute('aria-describedby', description ? description + ' ' + detail.id : detail.id);
    input.after(detail);
    firstInvalid ??= input;
  }
  summary.setAttribute('role', 'alert');
  summary.textContent = unmatched.length ? unmatched.join(' ') : error.message;
  summary.hidden = false;
  firstInvalid?.focus();
}
